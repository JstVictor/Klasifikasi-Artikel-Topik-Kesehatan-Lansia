<?php

namespace App\Http\Controllers;

use App\Models\ModelMetadata;
use App\Models\TrainingArticle;
use App\Services\ArticleClassifierService;
use App\Services\ArticleTextPreprocessor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TrainingDataController extends Controller
{
    public function index(Request $request): View
    {
        $query = TrainingArticle::query()->orderBy('id_artikel');

        if ($request->filled('q')) {
            $q = trim((string) $request->input('q'));
            $query->where(function ($sub) use ($q): void {
                $sub->where('judul', 'like', "%{$q}%")
                    ->orWhere('penyakit_utama', 'like', "%{$q}%")
                    ->orWhere('url_artikel', 'like', "%{$q}%");
            });
        }

        if ($request->filled('label')) {
            $query->where('label_final', $request->input('label'));
        }

        if ($request->filled('sumber')) {
            $query->where('sumber', $request->input('sumber'));
        }

        if ($request->input('filter') === 'latih') {
            $query->whereNotNull('label_latih');
        } elseif ($request->input('filter') === 'review') {
            $query->where('perlu_review', true);
        }

        $articles = $query->paginate(20)->withQueryString();
        $sources = TrainingArticle::query()
            ->select('sumber')
            ->distinct()
            ->orderBy('sumber')
            ->pluck('sumber');

        return view('training.index', [
            'articles' => $articles,
            'sources' => $sources,
            'allClasses' => ArticleTextPreprocessor::ALL_CLASSES,
            'modelMeta' => ModelMetadata::query()->latest('id')->first(),
            'stats' => [
                'total' => TrainingArticle::query()->count(),
                'latih' => TrainingArticle::query()->whereNotNull('label_latih')->count(),
                'yakin_aturan' => TrainingArticle::query()->where('yakin_aturan', true)->count(),
                'perlu_review' => TrainingArticle::query()->where('perlu_review', true)->count(),
            ],
        ]);
    }

    public function show(TrainingArticle $article): JsonResponse
    {
        return response()->json($article);
    }

    public function store(Request $request, ArticleTextPreprocessor $preprocessor): RedirectResponse
    {
        $validated = $request->validate([
            'sumber' => ['required', 'string', 'max:50'],
            'url_artikel' => ['required', 'url', 'max:500'],
            'judul' => ['required', 'string', 'min:5', 'max:500'],
            'isi_artikel' => ['required', 'string', 'min:50'],
            'tags' => ['nullable', 'string', 'max:300'],
            'label_latih' => ['required', Rule::in(ArticleTextPreprocessor::ALL_CLASSES)],
        ]);

        $isiBersih = $preprocessor->hapusBoilerplate($validated['isi_artikel']);
        $judulClean = $preprocessor->bersihkanTeks($validated['judul']);
        $teksClean = $preprocessor->bersihkanTeks($validated['judul'] . ' ' . $isiBersih);
        $words = preg_split('/\s+/u', trim($isiBersih)) ?: [];
        $jumlahKata = count($words);
        $rules = $preprocessor->evaluateRules(
            $validated['judul'],
            $isiBersih,
            (string) ($validated['tags'] ?? ''),
            $validated['sumber']
        );

        $nextId = ((int) TrainingArticle::query()->max('id_artikel')) + 1;
        $now = now();

        TrainingArticle::query()->create([
            'id_artikel' => $nextId,
            'sumber' => $validated['sumber'],
            'url_artikel' => $validated['url_artikel'],
            'judul' => $validated['judul'],
            'tanggal_publikasi' => $now->toIso8601String(),
            'kategori' => 'Kesehatan Lansia',
            'tags' => $validated['tags'] ?? null,
            'isi_artikel' => $validated['isi_artikel'],
            'tahun' => (int) $now->year,
            'bulan' => (int) $now->month,
            'nama_bulan' => $now->translatedFormat('F'),
            'tahun_bulan' => $now->format('Y-m'),
            'kuartal' => 'Q' . (int) ceil($now->month / 3),
            'hari' => $now->translatedFormat('l'),
            'tanggal_publikasi_clean' => $now->toDateString(),
            'isi_bersih' => $isiBersih,
            'judul_clean' => $judulClean,
            'teks_clean' => $teksClean,
            'jumlah_kata' => $jumlahKata,
            'estimasi_waktu_baca_menit' => max(1, (int) ceil($jumlahKata / ArticleTextPreprocessor::WORDS_PER_MIN)),
            'panjang_judul' => count(preg_split('/\s+/u', trim($validated['judul'])) ?: []),
            'jumlah_tags' => count(array_filter(array_map('trim', explode(',', (string) ($validated['tags'] ?? ''))))),
            'ringkasan' => mb_substr($isiBersih, 0, 250),
            'label_aturan' => $rules['label_aturan'],
            'yakin_aturan' => $rules['yakin_aturan'],
            'skor_teratas' => $rules['skor_teratas'],
            'skor_head' => $rules['skor_head'],
            'penyakit_utama' => $rules['penyakit_utama'],
            'label_manual' => $validated['label_latih'],
            'label_latih' => $validated['label_latih'],
            'label_final' => $validated['label_latih'],
            'sumber_label' => 'manual',
            'perlu_review' => false,
        ]);

        return redirect()
            ->route('training.index')
            ->with('status', "Data training baru (#{$nextId}) berhasil ditambahkan ke DatabaseBigdata. Klik 'Latih Ulang Model' agar model memperbarui bobotnya.");
    }

    public function updateLabel(Request $request, TrainingArticle $article): RedirectResponse
    {
        $validated = $request->validate([
            'label_manual' => ['required', Rule::in(ArticleTextPreprocessor::ALL_CLASSES)],
        ]);

        $article->update([
            'label_manual' => $validated['label_manual'],
            'label_latih' => $validated['label_manual'],
            'label_final' => $validated['label_manual'],
            'sumber_label' => 'manual',
            'perlu_review' => false,
        ]);

        return back()->with('status', "Label artikel #{$article->id_artikel} diperbarui ke '{$validated['label_manual']}' di DatabaseBigdata.");
    }

    public function retrain(ArticleClassifierService $classifier): RedirectResponse
    {
        @set_time_limit(120);
        $result = $classifier->trainFromDatabase(true);
        $cv = $result['cv_metrics'] ?? [];
        $acc = isset($cv['accuracy']) ? number_format($cv['accuracy'] * 100, 1) . '%' : '-';
        $f1 = isset($cv['macro_f1']) ? number_format($cv['macro_f1'], 3) : '-';

        return back()->with(
            'status',
            "Model berhasil dilatih ulang dari {$result['training_count']} artikel training di DatabaseBigdata ({$result['duration_sec']} dtk) — Akurasi 5-Fold CV: {$acc}, Macro-F1: {$f1}."
        );
    }
}
