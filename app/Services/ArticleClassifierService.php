<?php

namespace App\Services;

use App\Models\ModelMetadata;
use App\Models\TrainingArticle;
use RuntimeException;

class ArticleClassifierService
{
    private const MODEL_PATH = 'app/model/classifier_model.json';

    private const SEED = 42;

    private const MIN_DF = 2;

    private const MAX_DF_RATIO = 0.8;

    private const MAX_FEATURES = 60000;

    public function __construct(
        private readonly ArticleTextPreprocessor $preprocessor
    ) {}

    /**
     * Train TF-IDF + Balanced One-vs-Rest Logistic Regression directly from DatabaseBigdata.training_articles.
     *
     * @return array<string, mixed>
     */
    public function trainFromDatabase(bool $withCrossValidation = true): array
    {
        $start = microtime(true);

        $rows = TrainingArticle::query()
            ->whereNotNull('label_latih')
            ->where('label_latih', '!=', '')
            ->orderBy('id_artikel')
            ->get(['id_artikel', 'judul', 'isi_bersih', 'isi_artikel', 'teks_clean', 'label_latih']);

        $totalDatasetCount = TrainingArticle::query()->count();

        if ($rows->count() < 10) {
            throw new RuntimeException('Data training di DatabaseBigdata.training_articles terlalu sedikit untuk melatih model.');
        }

        $docs = [];
        $labels = [];
        $classCounts = [];

        foreach ($rows as $row) {
            $text = trim((string) $row->teks_clean);
            if ($text === '') {
                $body = trim((string) ($row->isi_bersih ?: $row->isi_artikel));
                $text = $this->preprocessor->bersihkanTeks(
                    $row->judul . ' ' . $this->preprocessor->hapusBoilerplate($body)
                );
            }
            if ($text === '') {
                continue;
            }

            $label = (string) $row->label_latih;
            $docs[] = $text;
            $labels[] = $label;
            $classCounts[$label] = ($classCounts[$label] ?? 0) + 1;
        }

        ksort($classCounts);
        $classes = array_keys($classCounts);

        $cvMetrics = null;
        if ($withCrossValidation) {
            $cvMetrics = $this->runStratifiedKFold($docs, $labels, $classes, 5);
        }

        $fitted = $this->fitModel($docs, $labels, $classes);
        $duration = round(microtime(true) - $start, 3);

        $modelPayload = [
            'model_name' => 'TF-IDF (1-2 gram) + Balanced One-vs-Rest Logistic Regression',
            'classes' => $classes,
            'vocab' => $fitted['vocab'],
            'idf' => $fitted['idf'],
            'weights' => $fitted['weights'],
            'biases' => $fitted['biases'],
            'trained_at' => now()->toIso8601String(),
        ];

        $modelFile = storage_path(self::MODEL_PATH);
        $dir = dirname($modelFile);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        file_put_contents($modelFile, json_encode($modelPayload, JSON_UNESCAPED_UNICODE));

        ModelMetadata::query()->create([
            'model_name' => $modelPayload['model_name'],
            'training_count' => count($docs),
            'total_dataset_count' => $totalDatasetCount,
            'vocabulary_size' => count($fitted['vocab']),
            'classes_count' => count($classes),
            'cv_accuracy' => $cvMetrics['accuracy'] ?? null,
            'cv_macro_f1' => $cvMetrics['macro_f1'] ?? null,
            'training_duration_sec' => $duration,
            'class_distribution_json' => $classCounts,
            'metrics_json' => $cvMetrics,
            'trained_at' => now(),
        ]);

        return [
            'training_count' => count($docs),
            'total_dataset_count' => $totalDatasetCount,
            'vocabulary_size' => count($fitted['vocab']),
            'classes_count' => count($classes),
            'duration_sec' => $duration,
            'cv_metrics' => $cvMetrics,
        ];
    }

    /**
     * Classify an article using the trained DatabaseBigdata model + rule-based weak supervision.
     *
     * @return array{
     *     predicted_label: string,
     *     confidence: float,
     *     rule_label: string,
     *     rule_confident: bool,
     *     ml_label: string,
     *     ml_confidence: float,
     *     metode: string,
     *     penyakit_utama: string|null,
     *     skor_teratas: int,
     *     skor_head: int,
     *     probabilities: array<string, float>,
     *     penyakit_terdeteksi: array<int, array<string, mixed>>,
     *     top_keywords: array<int, array{kata: string, skor: float}>,
     *     teks_clean: string,
     *     jumlah_kata: int,
     *     estimasi_waktu_baca_menit: int
     * }
     */
    public function predict(string $judul, string $isiArtikel, string $tags = '', string $sumber = ''): array
    {
        $model = $this->loadOrTrainModel();

        $isiBersih = $this->preprocessor->hapusBoilerplate($isiArtikel);
        $teksClean = $this->preprocessor->bersihkanTeks($judul . ' ' . $isiBersih);
        $words = $isiBersih !== '' ? (preg_split('/\s+/u', trim($isiBersih)) ?: []) : [];
        $jumlahKata = count($words);
        $waktuBaca = max(1, (int) ceil($jumlahKata / ArticleTextPreprocessor::WORDS_PER_MIN));

        $rules = $this->preprocessor->evaluateRules($judul, $isiBersih, $tags, $sumber);

        $vec = $this->vectorizeText($teksClean, $model['vocab'], $model['idf']);
        $probs = $this->predictProbabilities($vec, $model['classes'], $model['weights'], $model['biases']);

        arsort($probs);
        $mlLabel = (string) array_key_first($probs);
        $mlConfidence = round((float) ($probs[$mlLabel] ?? 0.0), 4);

        // Notebook safety guard:
        // Artikel tanpa sinyal penyakit di judul/tags/paragraf awal (skor_head == 0)
        // tidak boleh dilempar ke kelas penyakit oleh ML.
        $allowedWithoutHead = [
            ArticleTextPreprocessor::KELAS_UMUM,
            ArticleTextPreprocessor::KELAS_NON,
        ];
        $mlSafeLabel = (in_array($mlLabel, $allowedWithoutHead, true) || $rules['skor_head'] > 0)
            ? $mlLabel
            : $rules['label_aturan'];

        if ($rules['yakin_aturan']) {
            $predictedLabel = $rules['label_aturan'];
            $metode = ($predictedLabel === $mlLabel)
                ? 'Hybrid (Aturan Kata Kunci & Model ML Sepakat)'
                : 'Aturan Kata Kunci (Skor Yakin >= 6)';
            $confidence = $predictedLabel === $mlLabel
                ? max($mlConfidence, 0.85)
                : round((float) ($probs[$predictedLabel] ?? $mlConfidence), 4);
        } else {
            $predictedLabel = $mlSafeLabel;
            $metode = ($predictedLabel === $mlLabel)
                ? 'Model ML (TF-IDF + Logistic Regression)'
                : 'Hybrid Guard (Aturan + Model ML)';
            $confidence = round((float) ($probs[$predictedLabel] ?? $mlConfidence), 4);
        }

        $topKeywords = $this->extractTopKeywords($vec, $predictedLabel, $model);

        $roundedProbs = [];
        foreach ($probs as $cls => $val) {
            $roundedProbs[$cls] = round($val, 4);
        }

        return [
            'predicted_label' => $predictedLabel,
            'confidence' => $confidence,
            'rule_label' => $rules['label_aturan'],
            'rule_confident' => $rules['yakin_aturan'],
            'ml_label' => $mlLabel,
            'ml_confidence' => $mlConfidence,
            'metode' => $metode,
            'penyakit_utama' => $rules['penyakit_utama'],
            'skor_teratas' => $rules['skor_teratas'],
            'skor_head' => $rules['skor_head'],
            'probabilities' => $roundedProbs,
            'penyakit_terdeteksi' => $rules['penyakit_terdeteksi'],
            'top_keywords' => $topKeywords,
            'teks_clean' => $teksClean,
            'jumlah_kata' => $jumlahKata,
            'estimasi_waktu_baca_menit' => $waktuBaca,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function loadOrTrainModel(): array
    {
        $modelFile = storage_path(self::MODEL_PATH);
        if (! is_file($modelFile)) {
            $this->trainFromDatabase(true);
        }

        $decoded = json_decode((string) file_get_contents($modelFile), true);
        if (! is_array($decoded) || empty($decoded['vocab']) || empty($decoded['classes'])) {
            $this->trainFromDatabase(true);
            $decoded = json_decode((string) file_get_contents($modelFile), true);
        }

        return $decoded;
    }

    /**
     * @param  array<int, string>  $docs
     * @param  array<int, string>  $labels
     * @param  array<int, string>  $classes
     * @return array{
     *     vocab: array<string, int>,
     *     idf: array<int, float>,
     *     weights: array<int, array<int, float>>,
     *     biases: array<int, float>
     * }
     */
    private function fitModel(array $docs, array $labels, array $classes): array
    {
        $nDocs = count($docs);
        $docFreq = [];
        $docTokens = [];

        foreach ($docs as $idx => $text) {
            $tokens = $this->extractNgrams($text);
            $docTokens[$idx] = $tokens;
            foreach (array_keys($tokens) as $term) {
                $docFreq[$term] = ($docFreq[$term] ?? 0) + 1;
            }
        }

        $maxDf = (int) floor(self::MAX_DF_RATIO * $nDocs);
        $filtered = [];
        foreach ($docFreq as $term => $df) {
            if ($df >= self::MIN_DF && $df <= $maxDf) {
                $filtered[$term] = $df;
            }
        }

        arsort($filtered);
        if (count($filtered) > self::MAX_FEATURES) {
            $filtered = array_slice($filtered, 0, self::MAX_FEATURES, true);
        }

        $vocab = [];
        $idf = [];
        $termIdx = 0;
        foreach ($filtered as $term => $df) {
            $vocab[$term] = $termIdx;
            $idf[$termIdx] = log((1.0 + $nDocs) / (1.0 + $df)) + 1.0;
            $termIdx++;
        }

        $vocabSize = count($vocab);
        $vectors = [];
        foreach ($docTokens as $idx => $tokens) {
            $vectors[$idx] = $this->tokensToTfidf($tokens, $vocab, $idf);
        }

        $classToIdx = array_flip($classes);
        $nClasses = count($classes);
        $classCounts = array_fill(0, $nClasses, 0);
        $yIdx = [];
        foreach ($labels as $idx => $lbl) {
            $cIdx = $classToIdx[$lbl];
            $yIdx[$idx] = $cIdx;
            $classCounts[$cIdx]++;
        }

        // Balanced sample weights per class (capped inverse frequency)
        $classWeights = [];
        foreach ($classCounts as $cIdx => $cnt) {
            $classWeights[$cIdx] = $cnt > 0 ? min(6.0, $nDocs / ($nClasses * $cnt)) : 1.0;
        }

        $weights = array_fill(0, $nClasses, array_fill(0, $vocabSize, 0.0));
        $biases = array_fill(0, $nClasses, 0.0);

        // Deterministic shuffled order + One-vs-Rest Balanced SGD Logistic Regression
        $indices = range(0, $nDocs - 1);
        $epochs = 36;
        $baseLr = 0.95;
        $l2 = 0.00008;

        for ($epoch = 0; $epoch < $epochs; $epoch++) {
            $lr = $baseLr / (1.0 + 0.1 * $epoch);
            $shuffled = $this->deterministicShuffle($indices, self::SEED + $epoch);

            foreach ($shuffled as $i) {
                $vec = $vectors[$i];
                if ($vec === []) {
                    continue;
                }
                $trueClass = $yIdx[$i];
                $sampleWeight = $classWeights[$trueClass];

                for ($c = 0; $c < $nClasses; $c++) {
                    $target = ($c === $trueClass) ? 1.0 : 0.0;
                    $z = $biases[$c];
                    foreach ($vec as $fIdx => $val) {
                        $z += $weights[$c][$fIdx] * $val;
                    }
                    $z = max(-20.0, min(20.0, $z));
                    $pred = 1.0 / (1.0 + exp(-$z));

                    $w = ($target === 1.0) ? $sampleWeight : 1.0;
                    $grad = ($pred - $target) * $w;

                    $biases[$c] -= $lr * $grad * 0.4;
                    foreach ($vec as $fIdx => $val) {
                        $weights[$c][$fIdx] -= $lr * ($grad * $val + $l2 * $weights[$c][$fIdx]);
                    }
                }
            }
        }

        return [
            'vocab' => $vocab,
            'idf' => $idf,
            'weights' => $weights,
            'biases' => $biases,
        ];
    }

    /**
     * @param  array<int, string>  $docs
     * @param  array<int, string>  $labels
     * @param  array<int, string>  $classes
     * @return array<string, mixed>
     */
    private function runStratifiedKFold(array $docs, array $labels, array $classes, int $k = 5): array
    {
        $byClass = [];
        foreach ($labels as $idx => $lbl) {
            $byClass[$lbl][] = $idx;
        }

        $folds = array_fill(0, $k, []);
        foreach ($byClass as $lbl => $idxs) {
            $shuffled = $this->deterministicShuffle($idxs, self::SEED + crc32($lbl));
            foreach ($shuffled as $pos => $docIdx) {
                $folds[$pos % $k][] = $docIdx;
            }
        }

        $yTrue = [];
        $yPred = [];

        for ($f = 0; $f < $k; $f++) {
            $valSet = array_flip($folds[$f]);
            $trDocs = [];
            $trLabels = [];
            $vaDocs = [];
            $vaLabels = [];

            foreach ($docs as $idx => $doc) {
                if (isset($valSet[$idx])) {
                    $vaDocs[] = $doc;
                    $vaLabels[] = $labels[$idx];
                } else {
                    $trDocs[] = $doc;
                    $trLabels[] = $labels[$idx];
                }
            }

            $foldModel = $this->fitModel($trDocs, $trLabels, $classes);
            foreach ($vaDocs as $vIdx => $vDoc) {
                $vec = $this->vectorizeText($vDoc, $foldModel['vocab'], $foldModel['idf']);
                $probs = $this->predictProbabilities($vec, $classes, $foldModel['weights'], $foldModel['biases']);
                arsort($probs);
                $yTrue[] = $vaLabels[$vIdx];
                $yPred[] = (string) array_key_first($probs);
            }
        }

        $total = count($yTrue);
        $correct = 0;
        $perClass = [];

        foreach ($classes as $cls) {
            $perClass[$cls] = ['tp' => 0, 'fp' => 0, 'fn' => 0, 'support' => 0];
        }

        for ($i = 0; $i < $total; $i++) {
            $t = $yTrue[$i];
            $p = $yPred[$i];
            $perClass[$t]['support']++;
            if ($t === $p) {
                $correct++;
                $perClass[$t]['tp']++;
            } else {
                $perClass[$p]['fp']++;
                $perClass[$t]['fn']++;
            }
        }

        $report = [];
        $f1Sum = 0.0;
        foreach ($classes as $cls) {
            $tp = $perClass[$cls]['tp'];
            $fp = $perClass[$cls]['fp'];
            $fn = $perClass[$cls]['fn'];
            $prec = ($tp + $fp) > 0 ? $tp / ($tp + $fp) : 0.0;
            $rec = ($tp + $fn) > 0 ? $tp / ($tp + $fn) : 0.0;
            $f1 = ($prec + $rec) > 0 ? (2 * $prec * $rec) / ($prec + $rec) : 0.0;
            $f1Sum += $f1;

            $report[$cls] = [
                'precision' => round($prec, 3),
                'recall' => round($rec, 3),
                'f1' => round($f1, 3),
                'support' => $perClass[$cls]['support'],
            ];
        }

        return [
            'accuracy' => $total > 0 ? round($correct / $total, 4) : 0.0,
            'macro_f1' => count($classes) > 0 ? round($f1Sum / count($classes), 4) : 0.0,
            'per_class' => $report,
        ];
    }

    /**
     * @return array<string, int>
     */
    private function extractNgrams(string $text): array
    {
        $words = preg_split('/\s+/', trim($text)) ?: [];
        $counts = [];
        $len = count($words);

        for ($i = 0; $i < $len; $i++) {
            $w = $words[$i];
            if ($w === '') {
                continue;
            }
            $counts[$w] = ($counts[$w] ?? 0) + 1;
            if ($i + 1 < $len && $words[$i + 1] !== '') {
                $bi = $w . ' ' . $words[$i + 1];
                $counts[$bi] = ($counts[$bi] ?? 0) + 1;
            }
        }

        return $counts;
    }

    /**
     * @param  array<string, int>  $vocab
     * @param  array<int, float>  $idf
     * @return array<int, float>
     */
    private function vectorizeText(string $text, array $vocab, array $idf): array
    {
        return $this->tokensToTfidf($this->extractNgrams($text), $vocab, $idf);
    }

    /**
     * @param  array<string, int>  $tokens
     * @param  array<string, int>  $vocab
     * @param  array<int, float>  $idf
     * @return array<int, float>
     */
    private function tokensToTfidf(array $tokens, array $vocab, array $idf): array
    {
        $vec = [];
        $normSq = 0.0;

        foreach ($tokens as $term => $tf) {
            if (! isset($vocab[$term])) {
                continue;
            }
            $fIdx = $vocab[$term];
            $val = (1.0 + log((float) $tf)) * $idf[$fIdx];
            $vec[$fIdx] = $val;
            $normSq += $val * $val;
        }

        if ($normSq > 0.0) {
            $invNorm = 1.0 / sqrt($normSq);
            foreach ($vec as $fIdx => $val) {
                $vec[$fIdx] = $val * $invNorm;
            }
        }

        return $vec;
    }

    /**
     * @param  array<int, float>  $vec
     * @param  array<int, string>  $classes
     * @param  array<int, array<int, float>>  $weights
     * @param  array<int, float>  $biases
     * @return array<string, float>
     */
    private function predictProbabilities(array $vec, array $classes, array $weights, array $biases): array
    {
        $rawProbs = [];
        $sum = 0.0;

        foreach ($classes as $cIdx => $cls) {
            $z = $biases[$cIdx];
            foreach ($vec as $fIdx => $val) {
                $z += ($weights[$cIdx][$fIdx] ?? 0.0) * $val;
            }
            $z = max(-20.0, min(20.0, $z));
            $sig = 1.0 / (1.0 + exp(-$z));
            $rawProbs[$cls] = $sig;
            $sum += $sig;
        }

        if ($sum > 0.0) {
            foreach ($rawProbs as $cls => $p) {
                $rawProbs[$cls] = $p / $sum;
            }
        }

        return $rawProbs;
    }

    /**
     * @param  array<int, float>  $vec
     * @param  array<string, mixed>  $model
     * @return array<int, array{kata: string, skor: float}>
     */
    private function extractTopKeywords(array $vec, string $targetClass, array $model): array
    {
        $cIdx = array_search($targetClass, $model['classes'], true);
        if ($cIdx === false || $vec === []) {
            return [];
        }

        $reverseVocab = array_flip($model['vocab']);
        $weights = $model['weights'][$cIdx];
        $contrib = [];

        foreach ($vec as $fIdx => $tfidfVal) {
            $w = (float) ($weights[$fIdx] ?? 0.0);
            if ($w > 0.0) {
                $contrib[(string) $reverseVocab[$fIdx]] = round($w * $tfidfVal, 4);
            }
        }

        arsort($contrib);
        $top = [];
        foreach (array_slice($contrib, 0, 10, true) as $kata => $skor) {
            $top[] = ['kata' => $kata, 'skor' => $skor];
        }

        return $top;
    }

    /**
     * @param  array<int, int>  $items
     * @return array<int, int>
     */
    private function deterministicShuffle(array $items, int $seed): array
    {
        mt_srand($seed);
        $count = count($items);
        for ($i = $count - 1; $i > 0; $i--) {
            $j = mt_rand(0, $i);
            [$items[$i], $items[$j]] = [$items[$j], $items[$i]];
        }

        return $items;
    }
}
