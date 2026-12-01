<?php

namespace App\Http\Controllers;

use App\Models\ClassificationHistory;
use App\Models\ModelMetadata;
use App\Models\TrainingArticle;
use App\Services\ArticleClassifierService;
use App\Services\ArticleScraperService;
use App\Services\ArticleTextPreprocessor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class ClassifierController extends Controller
{
    public function index(Request $request): View
    {
        $modelMeta = ModelMetadata::query()->latest('id')->first();
        $recentHistories = ClassificationHistory::query()
            ->where('status', 'success')
            ->latest('id')
            ->limit(6)
            ->get();

        $selectedHistory = null;
        if ($request->filled('history')) {
            $selectedHistory = ClassificationHistory::query()->find($request->integer('history'));
        }

        $sampleArticles = TrainingArticle::query()
            ->whereIn('label_final', [
                ArticleTextPreprocessor::KELAS_DEMENSIA,
                ArticleTextPreprocessor::KELAS_TULANG,
                ArticleTextPreprocessor::KELAS_KARDIOMETA,
                ArticleTextPreprocessor::KELAS_NON,
            ])
            ->where('yakin_aturan', true)
            ->orderBy('id_artikel')
            ->limit(4)
            ->get(['id_artikel', 'sumber', 'judul', 'url_artikel', 'label_final']);

        return view('classifier.index', [
            'modelMeta' => $modelMeta,
            'recentHistories' => $recentHistories,
            'selectedHistory' => $selectedHistory,
            'sampleArticles' => $sampleArticles,
            'allClasses' => ArticleTextPreprocessor::ALL_CLASSES,
            'totalDataset' => TrainingArticle::query()->count(),
            'totalTraining' => TrainingArticle::query()->whereNotNull('label_latih')->count(),
        ]);
    }

    public function classify(
        Request $request,
        ArticleScraperService $scraper,
        ArticleClassifierService $classifier
    ): RedirectResponse {
        $mode = $request->input('input_mode', 'url');

        if ($mode === 'manual') {
            $validated = $request->validate([
                'judul' => ['required', 'string', 'min:5', 'max:450'],
                'isi_artikel' => ['required', 'string', 'min:50'],
                'url' => ['nullable', 'url', 'max:650'],
                'sumber' => ['nullable', 'string', 'max:100'],
                'tags' => ['nullable', 'string', 'max:300'],
            ], [
                'judul.required' => 'Judul artikel wajib diisi.',
                'isi_artikel.required' => 'Isi artikel wajib diisi minimal 50 karakter.',
            ]);

            $url = $validated['url'] ?? null;
            $sumber = trim((string) ($validated['sumber'] ?? 'Input Manual'));
            $judul = trim($validated['judul']);
            $isiArtikel = trim($validated['isi_artikel']);
            $tags = trim((string) ($validated['tags'] ?? ''));
            $penulis = null;
            $tanggal = null;
        } else {
            $validated = $request->validate([
                'url' => ['required', 'url', 'max:650'],
            ], [
                'url.required' => 'Masukkan link (URL) artikel terlebih dahulu.',
                'url.url' => 'Format link artikel tidak valid. Pastikan diawali http:// atau https://.',
            ]);

            $url = trim($validated['url']);

            try {
                $scraped = $scraper->scrape($url);
                $sumber = $scraped['sumber'];
                $judul = $scraped['judul'];
                $isiArtikel = $scraped['isi_artikel'];
                $tags = $scraped['tags'];
                $penulis = $scraped['penulis'];
                $tanggal = $scraped['tanggal'];
            } catch (Throwable $e) {
                ClassificationHistory::query()->create([
                    'url' => $url,
                    'input_mode' => 'url',
                    'sumber_domain' => $scraper->detectSourceName(strtolower((string) parse_url($url, PHP_URL_HOST))),
                    'status' => 'error',
                    'error_message' => $e->getMessage(),
                ]);

                return back()
                    ->withInput()
                    ->with('scrape_error', $e->getMessage());
            }
        }

        $prediction = $classifier->predict($judul, $isiArtikel, $tags, $sumber);

        $history = ClassificationHistory::query()->create([
            'url' => $url,
            'input_mode' => $mode,
            'sumber_domain' => $sumber,
            'judul' => mb_substr($judul, 0, 500),
            'penulis' => $penulis !== null ? mb_substr($penulis, 0, 150) : null,
            'tanggal_artikel' => $tanggal !== null ? mb_substr($tanggal, 0, 50) : null,
            'isi_artikel' => $isiArtikel,
            'teks_clean' => $prediction['teks_clean'],
            'predicted_label' => $prediction['predicted_label'],
            'confidence' => $prediction['confidence'],
            'rule_label' => $prediction['rule_label'],
            'rule_confident' => $prediction['rule_confident'],
            'ml_label' => $prediction['ml_label'],
            'metode' => $prediction['metode'],
            'penyakit_utama' => $prediction['penyakit_utama'],
            'probabilities_json' => $prediction['probabilities'],
            'penyakit_terdeteksi_json' => $prediction['penyakit_terdeteksi'],
            'top_keywords_json' => $prediction['top_keywords'],
            'jumlah_kata' => $prediction['jumlah_kata'],
            'estimasi_waktu_baca_menit' => $prediction['estimasi_waktu_baca_menit'],
            'status' => 'success',
        ]);

        return redirect()
            ->route('home', ['history' => $history->id])
            ->with('classify_success', 'Artikel berhasil diklasifikasikan menggunakan data training dari DatabaseBigdata!');
    }

    public function history(Request $request): View
    {
        $query = ClassificationHistory::query()->latest('id');

        if ($request->filled('q')) {
            $q = trim((string) $request->input('q'));
            $query->where(function ($sub) use ($q): void {
                $sub->where('judul', 'like', "%{$q}%")
                    ->orWhere('url', 'like', "%{$q}%")
                    ->orWhere('sumber_domain', 'like', "%{$q}%");
            });
        }

        if ($request->filled('label')) {
            $query->where('predicted_label', $request->input('label'));
        }

        return view('classifier.history', [
            'histories' => $query->paginate(15)->withQueryString(),
            'allClasses' => ArticleTextPreprocessor::ALL_CLASSES,
        ]);
    }

    public function destroyHistory(ClassificationHistory $history): RedirectResponse
    {
        $history->delete();

        return redirect()->route('history')->with('status', 'Riwayat klasifikasi dihapus.');
    }
}
