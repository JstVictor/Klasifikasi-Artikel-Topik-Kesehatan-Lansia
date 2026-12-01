<?php

namespace App\Console\Commands;

use App\Models\TrainingArticle;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ImportTrainingArticles extends Command
{
    protected $signature = 'bigdata:import-training {--path= : Path ke file CSV artikel_penyakit_lansia_clean.csv} {--fresh : Kosongkan tabel terlebih dahulu}';

    protected $description = 'Mengimpor dataset artikel_penyakit_lansia_clean.csv ke tabel training_articles di DatabaseBigdata';

    public function handle(): int
    {
        $path = $this->option('path') ?: storage_path('app/data/artikel_penyakit_lansia_clean.csv');

        if (! is_file($path)) {
            $this->error("File CSV tidak ditemukan: {$path}");

            return self::FAILURE;
        }

        if ($this->option('fresh')) {
            TrainingArticle::query()->truncate();
            $this->info('Tabel training_articles dikosongkan.');
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            $this->error("Gagal membuka file CSV: {$path}");

            return self::FAILURE;
        }

        $firstLine = fgets($handle);
        if ($firstLine === false) {
            fclose($handle);
            $this->error('File CSV kosong.');

            return self::FAILURE;
        }

        // Remove UTF-8 BOM if present
        $firstLine = preg_replace('/^\xEF\xBB\xBF/', '', $firstLine);
        $headers = str_getcsv($firstLine);
        $headers = array_map(static fn (?string $h): string => trim((string) $h), $headers);

        $now = now()->toDateTimeString();
        $batch = [];
        $totalImported = 0;

        while (($row = fgetcsv($handle)) !== false) {
            if (count($row) !== count($headers)) {
                continue;
            }

            $data = array_combine($headers, $row);
            if ($data === false) {
                continue;
            }

            $idArtikel = $this->toInt($data['id_artikel'] ?? null);
            if ($idArtikel === null) {
                continue;
            }

            $tanggalClean = trim((string) ($data['tanggal_publikasi_clean'] ?? ''));

            $batch[] = [
                'id_artikel' => $idArtikel,
                'sumber' => $this->limitStr($data['sumber'] ?? '', 50),
                'url_artikel' => $this->limitStr($data['url_artikel'] ?? '', 500),
                'judul' => $this->limitStr($data['judul'] ?? '', 500),
                'tanggal_publikasi' => $this->nullIfEmpty($data['tanggal_publikasi'] ?? null, 50),
                'kategori' => $this->nullIfEmpty($data['kategori'] ?? null, 100),
                'penulis' => $this->nullIfEmpty($data['penulis'] ?? null, 150),
                'tags' => $this->nullIfEmpty($data['tags'] ?? null),
                'isi_artikel' => (string) ($data['isi_artikel'] ?? ''),
                'tahun' => $this->toInt($data['tahun'] ?? null),
                'bulan' => $this->toInt($data['bulan'] ?? null),
                'nama_bulan' => $this->nullIfEmpty($data['nama_bulan'] ?? null, 20),
                'tahun_bulan' => $this->nullIfEmpty($data['tahun_bulan'] ?? null, 10),
                'kuartal' => $this->nullIfEmpty($data['kuartal'] ?? null, 5),
                'hari' => $this->nullIfEmpty($data['hari'] ?? null, 20),
                'tanggal_publikasi_clean' => $tanggalClean !== '' ? $tanggalClean : null,
                'isi_bersih' => $this->nullIfEmpty($data['isi_bersih'] ?? null),
                'judul_clean' => $this->nullIfEmpty($data['judul_clean'] ?? null, 500),
                'teks_clean' => $this->nullIfEmpty($data['teks_clean'] ?? null),
                'jumlah_kata' => $this->toInt($data['jumlah_kata'] ?? null) ?? 0,
                'estimasi_waktu_baca_menit' => $this->toInt($data['estimasi_waktu_baca_menit'] ?? null) ?? 1,
                'panjang_judul' => $this->toInt($data['panjang_judul'] ?? null) ?? 0,
                'jumlah_tags' => $this->toInt($data['jumlah_tags'] ?? null) ?? 0,
                'ringkasan' => $this->nullIfEmpty($data['ringkasan'] ?? null),
                'label_aturan' => $this->nullIfEmpty($data['label_aturan'] ?? null, 100),
                'yakin_aturan' => $this->toBool($data['yakin_aturan'] ?? false),
                'skor_teratas' => $this->toInt($data['skor_teratas'] ?? null) ?? 0,
                'skor_head' => $this->toInt($data['skor_head'] ?? null) ?? 0,
                'penyakit_utama' => $this->nullIfEmpty($data['penyakit_utama'] ?? null, 100),
                'label_manual' => $this->nullIfEmpty($data['label_manual'] ?? null, 100),
                'label_latih' => $this->nullIfEmpty($data['label_latih'] ?? null, 100),
                'label_ml' => $this->nullIfEmpty($data['label_ml'] ?? null, 100),
                'kepercayaan_ml' => $this->toFloat($data['kepercayaan_ml'] ?? null),
                'label_ml_dipakai' => $this->nullIfEmpty($data['label_ml_dipakai'] ?? null, 100),
                'label_final' => $this->nullIfEmpty($data['label_final'] ?? null, 100),
                'sumber_label' => $this->nullIfEmpty($data['sumber_label'] ?? null, 30),
                'perlu_review' => $this->toBool($data['perlu_review'] ?? false),
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if (count($batch) >= 100) {
                $this->upsertBatch($batch);
                $totalImported += count($batch);
                $batch = [];
            }
        }

        if ($batch !== []) {
            $this->upsertBatch($batch);
            $totalImported += count($batch);
        }

        fclose($handle);

        $countInDb = TrainingArticle::query()->count();
        $trainCount = TrainingArticle::query()->whereNotNull('label_latih')->count();

        $this->info("Berhasil mengimpor {$totalImported} baris CSV ke DatabaseBigdata.training_articles.");
        $this->info("Total di database: {$countInDb} artikel ({$trainCount} artikel berlabel latih).");

        return self::SUCCESS;
    }

    private function upsertBatch(array $batch): void
    {
        $updateColumns = array_keys($batch[0]);
        $updateColumns = array_values(array_diff($updateColumns, ['id_artikel', 'created_at']));

        DB::table('training_articles')->upsert($batch, ['id_artikel'], $updateColumns);
    }

    private function toInt(mixed $value): ?int
    {
        $str = trim((string) $value);
        if ($str === '' || ! is_numeric($str)) {
            return null;
        }

        return (int) round((float) $str);
    }

    private function toFloat(mixed $value): ?float
    {
        $str = trim((string) $value);
        if ($str === '' || ! is_numeric($str)) {
            return null;
        }

        return (float) $str;
    }

    private function toBool(mixed $value): bool
    {
        return in_array(strtolower(trim((string) $value)), ['true', '1', 'yes'], true);
    }

    private function nullIfEmpty(mixed $value, ?int $maxLen = null): ?string
    {
        $str = trim((string) $value);
        if ($str === '') {
            return null;
        }

        return $maxLen !== null ? mb_substr($str, 0, $maxLen) : $str;
    }

    private function limitStr(mixed $value, int $maxLen): string
    {
        return mb_substr(trim((string) $value), 0, $maxLen);
    }
}
