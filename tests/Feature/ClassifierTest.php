<?php

namespace Tests\Feature;

use App\Models\TrainingArticle;
use App\Services\ArticleTextPreprocessor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ClassifierTest extends TestCase
{
    use RefreshDatabase;

    private function seedSampleTrainingArticles(): void
    {
        $samples = [
            ['id_artikel' => 1, 'sumber' => 'KlikDokter', 'judul' => 'Mengenal Gejala Awal Alzheimer pada Lansia', 'isi' => 'Alzheimer adalah penyakit degeneratif otak yang menyebabkan demensia dan penurunan daya ingat serta fungsi kognitif pada orang tua.', 'label' => ArticleTextPreprocessor::KELAS_DEMENSIA],
            ['id_artikel' => 2, 'sumber' => 'HelloSehat', 'judul' => 'Cara Mencegah Osteoporosis dan Patah Tulang', 'isi' => 'Osteoporosis menyebabkan pengeroposan tulang dan nyeri sendi pada lansia sehingga meningkatkan risiko jatuh dan fraktur.', 'label' => ArticleTextPreprocessor::KELAS_TULANG],
            ['id_artikel' => 3, 'sumber' => 'Detik', 'judul' => 'Polisi Tangkap Pelaku Pencurian di Rumah Lansia', 'isi' => 'Polisi menangkap tersangka pencurian dan perampokan yang menyasar rumah warga di kawasan Bogor.', 'label' => ArticleTextPreprocessor::KELAS_NON],
            ['id_artikel' => 4, 'sumber' => 'KlikDokter', 'judul' => 'Mengatasi Hipertensi dan Diabetes pada Lansia', 'isi' => 'Penyakit jantung hipertensi dan diabetes melitus perlu kontrol gula darah serta tekanan darah secara rutin.', 'label' => ArticleTextPreprocessor::KELAS_KARDIOMETA],
            ['id_artikel' => 5, 'sumber' => 'Liputan6', 'judul' => 'Tips Mengatasi Insomnia dan Depresi Lansia', 'isi' => 'Gangguan tidur insomnia kecemasan stres dan depresi sering muncul pada usia lanjut karena kesepian.', 'label' => ArticleTextPreprocessor::KELAS_MENTAL],
            ['id_artikel' => 6, 'sumber' => 'HelloSehat', 'judul' => 'Waspada Pneumonia dan Sesak Napas pada Lansia', 'isi' => 'Infeksi saluran pernapasan pneumonia bronkitis dan asma menyebabkan sesak napas pada paru paru lansia.', 'label' => ArticleTextPreprocessor::KELAS_NAPAS],
            ['id_artikel' => 7, 'sumber' => 'KlikDokter', 'judul' => 'Masalah Gigi Mulut dan Katarak pada Lansia', 'isi' => 'Katarak glaukoma gagal ginjal asam lambung gerd dan kesehatan gigi mulut perlu diperiksa dokter.', 'label' => ArticleTextPreprocessor::KELAS_LAIN],
            ['id_artikel' => 8, 'sumber' => 'HelloSehat', 'judul' => 'Panduan Gizi Seimbang dan Olahraga Lansia', 'isi' => 'Menjaga kesehatan gaya hidup aktif senam nutrisi vitamin dan makanan bergizi membantu lansia tetap bugar.', 'label' => ArticleTextPreprocessor::KELAS_UMUM],
            ['id_artikel' => 9, 'sumber' => 'Detik', 'judul' => 'Pencegahan Demensia dan Pikun Sejak Dini', 'isi' => 'Demensia pikun parkinson dan gangguan kognitif dapat diperlambat dengan stimulasi otak.', 'label' => ArticleTextPreprocessor::KELAS_DEMENSIA],
            ['id_artikel' => 10, 'sumber' => 'Detik', 'judul' => 'Pencurian dan Kebakaran di Panti Jompo', 'isi' => 'Tim sar dan polisi mengevakuasi korban kebakaran serta menindak kasus pencurian.', 'label' => ArticleTextPreprocessor::KELAS_NON],
        ];

        $prep = app(ArticleTextPreprocessor::class);
        foreach ($samples as $s) {
            $clean = $prep->bersihkanTeks($s['judul'] . ' ' . $s['isi']);
            TrainingArticle::query()->create([
                'id_artikel' => $s['id_artikel'],
                'sumber' => $s['sumber'],
                'url_artikel' => 'https://example.com/artikel-' . $s['id_artikel'],
                'judul' => $s['judul'],
                'isi_artikel' => $s['isi'],
                'isi_bersih' => $s['isi'],
                'judul_clean' => $prep->bersihkanTeks($s['judul']),
                'teks_clean' => $clean,
                'tahun' => 2025,
                'jumlah_kata' => 20,
                'estimasi_waktu_baca_menit' => 1,
                'label_aturan' => $s['label'],
                'yakin_aturan' => true,
                'label_latih' => $s['label'],
                'label_final' => $s['label'],
                'sumber_label' => 'aturan',
            ]);
        }
    }

    public function test_main_pages_render_successfully(): void
    {
        $this->seedSampleTrainingArticles();

        $this->get(route('home'))->assertOk()->assertSee('Klasifikasi Link Artikel Berita Lansia');
        $this->get(route('training.index'))->assertOk()->assertSee('Dataset Training');
        $this->get(route('analytics.index'))->assertOk()->assertSee('Dashboard Analitik Interaktif');
        $this->get(route('analytics.data', ['sumber' => 'KlikDokter']))
            ->assertOk()
            ->assertJsonPath('filters.sumber', 'KlikDokter');
        $this->get(route('history'))->assertOk()->assertSee('Riwayat Klasifikasi');
    }

    public function test_url_classification_scrapes_and_classifies_alzheimer_article(): void
    {
        $this->seedSampleTrainingArticles();

        $fakeHtml = <<<'HTML'
<!DOCTYPE html>
<html>
<head>
    <title>Waspada Gejala Awal Demensia dan Alzheimer pada Lansia - KlikDokter</title>
    <meta property="og:title" content="Waspada Gejala Awal Demensia dan Alzheimer pada Lansia">
    <meta name="keywords" content="alzheimer, demensia, pikun">
</head>
<body>
    <article>
        <p>Penyakit Alzheimer dan demensia adalah gangguan kognitif yang sering menyerang lansia dan menurunkan daya ingat secara bertahap.</p>
        <p>Mengenali gejala awal pikun sangat penting agar dokter dapat memberikan penanganan medis yang tepat untuk kesehatan otak orang tua.</p>
    </article>
</body>
</html>
HTML;

        Http::fake([
            'https://www.klikdokter.com/*' => Http::response($fakeHtml, 200),
        ]);

        $response = $this->post(route('classify'), [
            'input_mode' => 'url',
            'url' => 'https://www.klikdokter.com/info-sehat/kesehatan-lansia/gejala-alzheimer',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('classification_histories', [
            'url' => 'https://www.klikdokter.com/info-sehat/kesehatan-lansia/gejala-alzheimer',
            'sumber_domain' => 'KlikDokter',
            'predicted_label' => ArticleTextPreprocessor::KELAS_DEMENSIA,
            'status' => 'success',
        ]);
    }

    public function test_manual_classification_detects_bone_joint_article(): void
    {
        $this->seedSampleTrainingArticles();

        $response = $this->post(route('classify'), [
            'input_mode' => 'manual',
            'judul' => 'Cara Mencegah Osteoporosis dan Nyeri Sendi pada Lansia',
            'sumber' => 'HelloSehat',
            'isi_artikel' => 'Osteoporosis menyebabkan tulang keropos dan patah tulang pada lansia. Selain itu osteoartritis atau nyeri lutut dan radang sendi sering memicu risiko jatuh saat beraktivitas.',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('classification_histories', [
            'input_mode' => 'manual',
            'predicted_label' => ArticleTextPreprocessor::KELAS_TULANG,
            'status' => 'success',
        ]);
    }

    public function test_training_article_can_be_added_and_relabeled(): void
    {
        $this->seedSampleTrainingArticles();

        $this->post(route('training.store'), [
            'sumber' => 'Detik',
            'url_artikel' => 'https://health.detik.com/berita-detikhealth/d-999999/test-artikel',
            'judul' => 'Tips Menjaga Tekanan Darah dan Jantung Lansia',
            'isi_artikel' => 'Hipertensi atau tekanan darah tinggi serta penyakit jantung perlu dipantau rutin pada lansia agar terhindar dari stroke.',
            'label_latih' => ArticleTextPreprocessor::KELAS_KARDIOMETA,
        ])->assertRedirect(route('training.index'));

        $article = TrainingArticle::query()->where('id_artikel', 11)->firstOrFail();
        $this->assertSame(ArticleTextPreprocessor::KELAS_KARDIOMETA, $article->label_final);

        $this->patch(route('training.update-label', $article), [
            'label_manual' => ArticleTextPreprocessor::KELAS_UMUM,
        ])->assertRedirect();

        $article->refresh();
        $this->assertSame(ArticleTextPreprocessor::KELAS_UMUM, $article->label_manual);
        $this->assertSame('manual', $article->sumber_label);
    }
}
