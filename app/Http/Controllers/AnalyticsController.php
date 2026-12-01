<?php

namespace App\Http\Controllers;

use App\Models\ClassificationHistory;
use App\Models\ModelMetadata;
use App\Models\TrainingArticle;
use App\Services\ArticleTextPreprocessor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AnalyticsController extends Controller
{
    public function index(Request $request): View
    {
        $payload = $this->buildAnalyticsPayload($request);
        $sources = TrainingArticle::query()
            ->select('sumber')
            ->distinct()
            ->orderBy('sumber')
            ->pluck('sumber');

        $years = TrainingArticle::query()
            ->select('tahun')
            ->whereNotNull('tahun')
            ->distinct()
            ->orderBy('tahun')
            ->pluck('tahun')
            ->map(static fn ($y): string => (int) $y <= 2019 ? '<= 2019' : (string) $y)
            ->unique()
            ->values();

        return view('analytics.index', [
            'initialPayload' => $payload,
            'sources' => $sources,
            'years' => $years,
            'allClasses' => ArticleTextPreprocessor::ALL_CLASSES,
            'modelMeta' => ModelMetadata::query()->latest('id')->first(),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        return response()->json($this->buildAnalyticsPayload($request));
    }

    /**
     * @return array<string, mixed>
     */
    private function buildAnalyticsPayload(Request $request): array
    {
        $baseQuery = $this->applyFilters(TrainingArticle::query(), $request);

        $totalArticles = (clone $baseQuery)->count();
        $trainingArticles = (clone $baseQuery)->whereNotNull('label_latih')->count();
        $reviewCount = (clone $baseQuery)->where('perlu_review', true)->count();
        $avgWordCount = (int) round((float) ((clone $baseQuery)->avg('jumlah_kata') ?? 0));
        $avgConfidence = round((float) ((clone $baseQuery)->whereNotNull('kepercayaan_ml')->avg('kepercayaan_ml') ?? 0), 4);

        $classDistribution = (clone $baseQuery)
            ->select('label_final', DB::raw('COUNT(*) as total'))
            ->groupBy('label_final')
            ->orderByDesc('total')
            ->get()
            ->map(static fn ($r): array => [
                'label' => (string) $r->label_final,
                'total' => (int) $r->total,
            ])
            ->values();

        $sourceDistribution = (clone $baseQuery)
            ->select('sumber', DB::raw('COUNT(*) as total'))
            ->groupBy('sumber')
            ->orderByDesc('total')
            ->get()
            ->map(static fn ($r): array => [
                'label' => (string) $r->sumber,
                'total' => (int) $r->total,
            ])
            ->values();

        $topDiseases = (clone $baseQuery)
            ->select('penyakit_utama', DB::raw('COUNT(*) as total'))
            ->whereNotNull('penyakit_utama')
            ->where('penyakit_utama', '!=', '')
            ->groupBy('penyakit_utama')
            ->orderByDesc('total')
            ->limit(15)
            ->get()
            ->map(static fn ($r): array => [
                'label' => (string) $r->penyakit_utama,
                'total' => (int) $r->total,
            ])
            ->values();

        // Yearly trend (total + stacked by label_final)
        $yearlyClassRows = (clone $baseQuery)
            ->select('tahun', 'label_final', DB::raw('COUNT(*) as total'))
            ->whereNotNull('tahun')
            ->groupBy('tahun', 'label_final')
            ->orderBy('tahun')
            ->get();

        $yearBuckets = [];
        $stackedByClass = [];
        foreach (ArticleTextPreprocessor::ALL_CLASSES as $cls) {
            $stackedByClass[$cls] = [];
        }

        foreach ($yearlyClassRows as $row) {
            $yr = (int) $row->tahun <= 2019 ? '<= 2019' : (string) $row->tahun;
            $yearBuckets[$yr] = ($yearBuckets[$yr] ?? 0) + (int) $row->total;
            $cls = (string) $row->label_final;
            $stackedByClass[$cls][$yr] = ($stackedByClass[$cls][$yr] ?? 0) + (int) $row->total;
        }

        $yearLabels = array_keys($yearBuckets);
        $yearTotals = array_values($yearBuckets);
        $yearStacked = [];
        foreach ($stackedByClass as $cls => $map) {
            $series = [];
            foreach ($yearLabels as $yr) {
                $series[] = $map[$yr] ?? 0;
            }
            if (array_sum($series) > 0) {
                $yearStacked[] = [
                    'label' => $cls,
                    'data' => $series,
                ];
            }
        }

        // Confidence score histogram buckets
        $confRow = (clone $baseQuery)
            ->selectRaw("
                SUM(CASE WHEN kepercayaan_ml IS NOT NULL AND kepercayaan_ml < 0.30 THEN 1 ELSE 0 END) as b_low,
                SUM(CASE WHEN kepercayaan_ml >= 0.30 AND kepercayaan_ml < 0.50 THEN 1 ELSE 0 END) as b_mid_low,
                SUM(CASE WHEN kepercayaan_ml >= 0.50 AND kepercayaan_ml < 0.75 THEN 1 ELSE 0 END) as b_mid_high,
                SUM(CASE WHEN kepercayaan_ml >= 0.75 THEN 1 ELSE 0 END) as b_high
            ")
            ->first();

        $confidenceBuckets = [
            ['label' => '< 30% (Sangat Ragu)', 'total' => (int) ($confRow->b_low ?? 0)],
            ['label' => '30% - 49% (Perlu Review)', 'total' => (int) ($confRow->b_mid_low ?? 0)],
            ['label' => '50% - 74% (Cukup Yakin)', 'total' => (int) ($confRow->b_mid_high ?? 0)],
            ['label' => '75% - 100% (Sangat Yakin)', 'total' => (int) ($confRow->b_high ?? 0)],
        ];

        $sampleArticles = (clone $baseQuery)
            ->orderByDesc('kepercayaan_ml')
            ->orderBy('id_artikel')
            ->limit(15)
            ->get([
                'id',
                'id_artikel',
                'sumber',
                'judul',
                'url_artikel',
                'tanggal_publikasi_clean',
                'label_final',
                'penyakit_utama',
                'kepercayaan_ml',
                'jumlah_kata',
                'sumber_label',
                'perlu_review',
            ]);

        return [
            'summary' => [
                'total_articles' => $totalArticles,
                'training_articles' => $trainingArticles,
                'review_count' => $reviewCount,
                'avg_word_count' => $avgWordCount,
                'avg_confidence' => $avgConfidence,
                'total_classified' => ClassificationHistory::query()->where('status', 'success')->count(),
            ],
            'classDistribution' => $classDistribution,
            'sourceDistribution' => $sourceDistribution,
            'topDiseases' => $topDiseases,
            'yearly' => [
                'labels' => $yearLabels,
                'totals' => $yearTotals,
                'stacked' => $yearStacked,
            ],
            'confidenceBuckets' => $confidenceBuckets,
            'articles' => $sampleArticles,
            'filters' => [
                'label' => $request->input('label', ''),
                'sumber' => $request->input('sumber', ''),
                'tahun' => $request->input('tahun', ''),
                'penyakit' => $request->input('penyakit', ''),
                'scope' => $request->input('scope', ''),
                'q' => $request->input('q', ''),
            ],
        ];
    }

    private function applyFilters(Builder $query, Request $request): Builder
    {
        if ($request->filled('label')) {
            $query->where('label_final', $request->input('label'));
        }

        if ($request->filled('sumber')) {
            $query->where('sumber', $request->input('sumber'));
        }

        if ($request->filled('penyakit')) {
            $query->where('penyakit_utama', $request->input('penyakit'));
        }

        if ($request->filled('tahun')) {
            $tahun = (string) $request->input('tahun');
            if ($tahun === '<= 2019') {
                $query->where('tahun', '<=', 2019);
            } elseif (is_numeric($tahun)) {
                $query->where('tahun', (int) $tahun);
            }
        }

        if ($request->input('scope') === 'latih') {
            $query->whereNotNull('label_latih');
        } elseif ($request->input('scope') === 'review') {
            $query->where('perlu_review', true);
        } elseif ($request->input('scope') === 'yakin') {
            $query->where('yakin_aturan', true);
        }

        if ($request->filled('q')) {
            $q = trim((string) $request->input('q'));
            $query->where(function (Builder $sub) use ($q): void {
                $sub->where('judul', 'like', "%{$q}%")
                    ->orWhere('penyakit_utama', 'like', "%{$q}%")
                    ->orWhere('sumber', 'like', "%{$q}%");
            });
        }

        return $query;
    }
}
