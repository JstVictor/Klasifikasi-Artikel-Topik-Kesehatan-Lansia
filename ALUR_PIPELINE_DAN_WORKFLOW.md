# Alur Pipeline & Cara Kerja Website Klasifikasi Artikel Lansia

**Topik:** Analisis Topik Kesehatan Lansia pada Portal Berita Indonesia  
**Framework:** Laravel 13 (PHP 8.3) + MySQL Laragon (`DatabaseBigdata`)  
**Sumber Data Training:** `artikel_penyakit_lansia_clean.csv` (**1.131 artikel bersih**, **850 artikel berlabel latih**, **8 kelas topik**)

---

## 1. Ringkasan Arsitektur Sistem

Website ini bekerja dengan menggabungkan dua hal:
1. **Pipeline Machine Learning & Aturan Kata Kunci (Hybrid)** yang dilatih langsung dari data di database MySQL Laragon (`DatabaseBigdata`).
2. **Alur Web MVC Laravel** (Route → Controller → Service → Model/Database → View) untuk menerima link artikel dari pengguna, mengambil teks beritanya secara otomatis, lalu menampilkan hasil klasifikasi beserta penjelasannya.

---

## 2. Alur Pipeline Big Data (Secara Tertulis)

Pipeline sistem ini dibagi menjadi dua fase: **Fase Persiapan & Training** dan **Fase Klasifikasi Link Baru**.

### Fase A — Persiapan Database & Training Model (`DatabaseBigdata`)

1. **Extract & Transform Awal (Sudah Selesai di Colab)**  
   Dataset mentah berita lansia dibersihkan menjadi file `artikel_penyakit_lansia_clean.csv` (1.131 baris, 37 kolom) dan disimpan di `storage/app/data/artikel_penyakit_lansia_clean.csv`.
2. **Load ke Database Laragon (`DatabaseBigdata`)**  
   Perintah `php artisan bigdata:import-training` (`app/Console/Commands/ImportTrainingArticles.php`) membaca file CSV dan menyimpannya ke tabel `training_articles` di database MySQL `DatabaseBigdata`.
   - Total data di tabel `training_articles`: **1.131 artikel**.
   - Artikel yang dipakai untuk melatih model (`label_latih` tidak kosong): **850 artikel** di **8 kelas**.
3. **Training Model TF-IDF + Logistic Regression dari Database**  
   Perintah `php artisan bigdata:train-model` (`app/Console/Commands/TrainClassifierModel.php`) atau tombol **"Latih Ulang Model dari Database"** memanggil `ArticleClassifierService::trainFromDatabase()`:
   - Mengambil 850 artikel `label_latih` langsung dari `DatabaseBigdata.training_articles`.
   - Memecah `teks_clean` menjadi kata tunggal dan pasangan 2 kata (**unigram + bigram**), membuang kata terlalu jarang (`min_df = 2`) dan terlalu umum (`max_df = 80%`), lalu menghitung bobot **TF-IDF** (terbentuk **37.267 fitur**).
   - Melatih **One-vs-Rest Balanced Logistic Regression** untuk membedakan 8 kelas.
   - Mengevaluasi performa dengan **5-Fold Stratified Cross-Validation** (hasil: **Accuracy = 0.88**, **Macro-F1 = 0.6864**).
   - Menyimpan bobot model ke `storage/app/model/classifier_model.json` dan mencatat riwayat evaluasinya ke tabel `model_metadata`.

### Fase B — Klasifikasi Link Artikel Baru (Saat User Pakai Website)

1. **Input URL:** Pengguna memasukkan link artikel berita/kesehatan (atau memakai mode teks manual sebagai cadangan).
2. **Web Scraping:** Mengambil HTML dari link, membuang elemen pengganggu (`script`, `nav`, `footer`, `ads`, `baca-juga`), lalu mengekstrak `judul`, `isi_artikel`, `tags`, `penulis`, dan `sumber`.
3. **Text Preprocessing:** Menghapus kalimat *boilerplate* (*"Baca juga: ..."*, *"Ditinjau oleh ..."*), mengubah teks ke huruf kecil, membuang angka & tanda baca, serta menghapus *stopwords* bahasa Indonesia (termasuk kata netral seperti `lansia`, `manula`, `lanjut`, `usia`).
4. **Penilaian Dua Jalur (Hybrid):**
   - **Jalur 1 (Aturan Kata Kunci):** Menghitung kecocokan kamus regex penyakit (`PENYAKIT`) dengan bobot:
     - `skor_head = (8 × hit judul) + (4 × hit tags) + (2 × hit 500 karakter awal isi)`
     - `skor_total = skor_head + min(hit seluruh isi, 5)`
     - Ditambah pengecekan sinyal berita non-kesehatan (`NON_KESEHATAN`) dan kesehatan umum (`KESEHATAN_UMUM`).
   - **Jalur 2 (Model ML TF-IDF):** Mengubah teks bersih menjadi vektor TF-IDF dan menghitung probabilitas ke-8 kelas.
5. **Keputusan Akhir & Hybrid Guard:** Menentukan label akhir berdasarkan hasil aturan dan ML (penjelasan detail ada di Bagian 4).
6. **Simpan & Tampilkan:** Menyimpan hasil ke tabel `classification_histories` di `DatabaseBigdata` dan menampilkannya ke halaman web.

---

## 3. Step-by-Step Alur Kerja Saat User Memasukkan URL (Alur Laravel)

```text
[User di Browser]
       │  1. Buka halaman utama (GET /)
       ▼
[routes/web.php] ──▶ [ClassifierController::index()] ──▶ [View: classifier/index.blade.php]
       │
       │  2. User isi URL artikel & klik "Klasifikasikan Artikel" (POST /classify)
       ▼
[routes/web.php] ──▶ [ClassifierController::classify()]
       │
       ├──▶ 3. Validasi format URL (wajib http/https)
       │
       ├──▶ 4. Panggil ArticleScraperService::scrape($url)
       │         └─ Ambil HTML, cek anti-bot, parse DOM -> judul, isi_artikel, tags, sumber
       │            (Jika gagal scraping -> simpan error ke DB & tampilkan pesan error)
       │
       ├──▶ 5. Panggil ArticleClassifierService::predict($judul, $isiArtikel, $tags, $sumber)
       │         ├─ ArticleTextPreprocessor -> bersihkan teks & hitung skor aturan (evaluateRules)
       │         └─ Hitung vektor TF-IDF & probabilitas 8 kelas + keputusan Hybrid
       │
       ├──▶ 6. Simpan hasil ke tabel `classification_histories` di DatabaseBigdata
       │
       └──▶ 7. Redirect ke GET /?history={id}
                 ▼
            [ClassifierController::index()] ambil data history dari DB
                 ▼
            [View: classifier/index.blade.php] tampilkan hasil klasifikasi ke user
```

### Penjelasan Rinci Tiap Langkah:

1. **User membuka website (`GET /`)**
   - `routes/web.php` mengarahkan URL `/` ke `ClassifierController::index()` (`app/Http/Controllers/ClassifierController.php`).
   - Controller mengambil status model terbaru (`ModelMetadata`), 6 riwayat klasifikasi terakhir (`ClassificationHistory`), 4 contoh link uji cepat (`TrainingArticle`), dan total data di database, lalu menampilkannya lewat view `resources/views/classifier/index.blade.php`.

2. **User memasukkan link artikel dan menekan tombol "Klasifikasikan Artikel"**
   - Form di `resources/views/classifier/index.blade.php` mengirim request `POST` ke route `/classify` (`name('classify')`) dengan parameter `input_mode = "url"` dan `url`.
   - `routes/web.php` meneruskan request ke `ClassifierController::classify()`.

3. **Validasi URL di `ClassifierController::classify()`**
   - Controller memvalidasi bahwa `url` tidak kosong dan berformat URL valid. Jika tidak valid, pengguna langsung dikembalikan ke form dengan pesan error.

4. **Scraping konten artikel di `ArticleScraperService::scrape()`** (`app/Services/ArticleScraperService.php`)
   - Memastikan URL mengarah ke domain publik (bukan IP lokal/privat).
   - Mengunduh HTML halaman web melalui HTTP client Laravel.
   - Jika situs memblokir / memunculkan tantangan anti-bot, sistem melempar pesan error yang dicatat ke `classification_histories` (`status = 'error'`) lalu mengarahkan user untuk memakai tab **Input Teks Manual (Cadangan)**.
   - Jika berhasil, `parseHtml()` mengekstrak metadata (`og:title`, JSON-LD, `author`, `keywords`), membersihkan tag HTML pengganggu, dan mengambil paragraf isi artikel sesuai struktur portal (`Detik`, `Liputan6`, `KlikDokter`, `HelloSehat`, `AntaraNews`, `Kompas`, `Alodokter`, `Halodoc`, atau fallback `<article>`/`<p>`).

5. **Preprocessing & Klasifikasi di `ArticleClassifierService::predict()`** (`app/Services/ArticleClassifierService.php`)
   - Memuat model dari `storage/app/model/classifier_model.json` (jika belum ada, otomatis melatih dari `DatabaseBigdata.training_articles`).
   - Memanggil `ArticleTextPreprocessor` (`app/Services/ArticleTextPreprocessor.php`) untuk membuat `isi_bersih`, `teks_clean`, menghitung `jumlah_kata` dan `estimasi_waktu_baca_menit`, serta menjalankan `evaluateRules()` untuk mendapatkan `label_aturan`, `yakin_aturan`, `skor_head`, `skor_teratas`, dan daftar `penyakit_terdeteksi`.
   - Mengubah `teks_clean` menjadi vektor TF-IDF dan menghitung probabilitas 8 kelas menggunakan bobot Logistic Regression.
   - Menentukan label final (*Hybrid* / *Hybrid Guard* / *Model ML*) dan mengekstrak 10 kata paling berpengaruh (`top_keywords`).

6. **Menyimpan hasil ke `DatabaseBigdata`**
   - `ClassifierController::classify()` menyimpan seluruh hasil ke tabel `classification_histories` melalui model `ClassificationHistory` (`app/Models/ClassificationHistory.php`).

7. **Menampilkan hasil ke halaman web (`View`)**
   - `ClassifierController::classify()` melakukan `redirect()->route('home', ['history' => $history->id])`.
   - Browser membuka `GET /?history={id}` → masuk lagi ke `ClassifierController::index()`, mengambil baris `$selectedHistory` dari tabel `classification_histories`, dan mengirimkannya ke `resources/views/classifier/index.blade.php` untuk dirender menjadi kartu hasil klasifikasi, bar probabilitas 8 kelas, daftar penyakit terdeteksi, kata kunci TF-IDF, dan pratinjau teks bersih.

---

## 4. Kenapa Hasil Akhir Bisa Berbeda dengan Bar Probabilitas Tertinggi? (Penjelasan Hybrid Guard)

Pada tampilan hasil, **Distribusi Probabilitas 8 Kelas** menampilkan skor mentah dari **Model ML (TF-IDF)** saja, sedangkan **Hasil Klasifikasi Akhir** ditentukan oleh gabungan **Aturan + Model ML**:

1. **Jika aturan kata kunci `Yakin`** (`skor_teratas >= 6`, `rasio >= 0.6`, dan `skor_head > 0`):  
   Sistem memakai label aturan. Jika Model ML juga memilih kelas yang sama, metodenya disebut **Hybrid (Aturan Kata Kunci & Model ML Sepakat)**.
2. **Jika aturan `Ambigu` dan ada penyakit di bagian kepala (`skor_head > 0`) atau ML menebak `Kesehatan Lansia Umum` / `Non-Kesehatan`:**  
   Sistem memakai prediksi dari **Model ML**.
3. **Jika aturan `Ambigu`, tidak ada kata penyakit di judul/tags/paragraf awal (`skor_head == 0`), tetapi ML menebak kelas penyakit spesifik (misalnya `Demensia` 36,5%):**  
   **Hybrid Guard aktif** — sistem menahan/memblokir tebakan penyakit dari ML agar tidak salah kaprah menganggap artikel kesehatan umum sebagai penyakit tertentu, lalu mengembalikan hasilnya ke **`Kesehatan Lansia Umum`** (atau **`Non-Kesehatan`**).

---

## 5. Daftar Menu & Alur Controller → View Lainnya

| Menu di Website | Route | Controller & Method | Model / Service yang Dipakai | View (Tampilan) |
|---|---|---|---|---|
| **Klasifikasi Link** | `GET /` | `ClassifierController::index` | `ModelMetadata`, `ClassificationHistory`, `TrainingArticle` | `resources/views/classifier/index.blade.php` |
| **Proses Klasifikasi** | `POST /classify` | `ClassifierController::classify` | `ArticleScraperService`, `ArticleClassifierService`, `ClassificationHistory` | Redirect ke `GET /?history={id}` |
| **Data Training** | `GET /training-data` | `TrainingDataController::index` | `TrainingArticle`, `ModelMetadata` | `resources/views/training/index.blade.php` |
| **Detail Data Training** | `GET /training-data/{article}` | `TrainingDataController::show` | `TrainingArticle` | JSON untuk modal detail di `training/index.blade.php` |
| **Tambah Data Latih** | `POST /training-data` | `TrainingDataController::store` | `ArticleTextPreprocessor`, `TrainingArticle` | Redirect ke `/training-data` |
| **Edit Label Manual** | `PATCH /training-data/{article}/label` | `TrainingDataController::updateLabel` | `TrainingArticle` | Redirect ke `/training-data` |
| **Latih Ulang Model** | `POST /training-data/retrain` | `TrainingDataController::retrain` | `ArticleClassifierService` | Redirect ke `/training-data` |
| **Dashboard Analitik** | `GET /analytics` | `AnalyticsController::index` | `TrainingArticle`, `ModelMetadata`, `ClassificationHistory` | `resources/views/analytics/index.blade.php` |
| **Riwayat Klasifikasi** | `GET /history` | `ClassifierController::history` | `ClassificationHistory` | `resources/views/classifier/history.blade.php` |

---

## 6. 8 Kelas Klasifikasi pada Sistem

1. `Demensia & Gangguan Kognitif`
2. `Tulang, Sendi & Otot`
3. `Kardiometabolik (Jantung, Stroke, Diabetes)`
4. `Gangguan Mental & Tidur`
5. `Pernapasan & Infeksi`
6. `Penyakit Lainnya`
7. `Kesehatan Lansia Umum`
8. `Non-Kesehatan`

---

## 7. Cara Menjalankan Proyek di Komputer Lokal (Laragon)

1. Pastikan service **MySQL** di **Laragon** sudah berjalan (`database: DatabaseBigdata`).
2. Buka terminal di folder `d:\Projek Big Data`, lalu jalankan:
   ```powershell
   php artisan serve
   ```
3. Buka browser dan akses: **`http://127.0.0.1:8000`**
4. *(Opsional)* Perintah CLI yang tersedia:
   - Impor ulang CSV ke `DatabaseBigdata`: `php artisan bigdata:import-training`
   - Latih ulang model dari `DatabaseBigdata`: `php artisan bigdata:train-model`
   - Jalankan automated test: `php artisan test`
