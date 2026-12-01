<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClassificationHistory extends Model
{
    protected $table = 'classification_histories';

    protected $fillable = [
        'url',
        'input_mode',
        'sumber_domain',
        'judul',
        'penulis',
        'tanggal_artikel',
        'isi_artikel',
        'teks_clean',
        'predicted_label',
        'confidence',
        'rule_label',
        'rule_confident',
        'ml_label',
        'metode',
        'penyakit_utama',
        'probabilities_json',
        'penyakit_terdeteksi_json',
        'top_keywords_json',
        'jumlah_kata',
        'estimasi_waktu_baca_menit',
        'status',
        'error_message',
    ];

    protected $casts = [
        'confidence' => 'float',
        'rule_confident' => 'boolean',
        'probabilities_json' => 'array',
        'penyakit_terdeteksi_json' => 'array',
        'top_keywords_json' => 'array',
    ];
}
