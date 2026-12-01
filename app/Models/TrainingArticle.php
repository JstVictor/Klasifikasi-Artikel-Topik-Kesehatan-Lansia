<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TrainingArticle extends Model
{
    protected $table = 'training_articles';

    protected $fillable = [
        'id_artikel',
        'sumber',
        'url_artikel',
        'judul',
        'tanggal_publikasi',
        'kategori',
        'penulis',
        'tags',
        'isi_artikel',
        'tahun',
        'bulan',
        'nama_bulan',
        'tahun_bulan',
        'kuartal',
        'hari',
        'tanggal_publikasi_clean',
        'isi_bersih',
        'judul_clean',
        'teks_clean',
        'jumlah_kata',
        'estimasi_waktu_baca_menit',
        'panjang_judul',
        'jumlah_tags',
        'ringkasan',
        'label_aturan',
        'yakin_aturan',
        'skor_teratas',
        'skor_head',
        'penyakit_utama',
        'label_manual',
        'label_latih',
        'label_ml',
        'kepercayaan_ml',
        'label_ml_dipakai',
        'label_final',
        'sumber_label',
        'perlu_review',
    ];

    protected $casts = [
        'yakin_aturan' => 'boolean',
        'perlu_review' => 'boolean',
        'kepercayaan_ml' => 'float',
        'tanggal_publikasi_clean' => 'date',
    ];
}
