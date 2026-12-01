<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('training_articles', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('id_artikel')->unique();
            $table->string('sumber', 50)->index();
            $table->string('url_artikel', 500);
            $table->string('judul', 500);
            $table->string('tanggal_publikasi', 50)->nullable();
            $table->string('kategori', 100)->nullable();
            $table->string('penulis', 150)->nullable();
            $table->text('tags')->nullable();
            $table->longText('isi_artikel');
            $table->smallInteger('tahun')->nullable()->index();
            $table->unsignedTinyInteger('bulan')->nullable();
            $table->string('nama_bulan', 20)->nullable();
            $table->string('tahun_bulan', 10)->nullable();
            $table->string('kuartal', 5)->nullable();
            $table->string('hari', 20)->nullable();
            $table->date('tanggal_publikasi_clean')->nullable();
            $table->longText('isi_bersih')->nullable();
            $table->string('judul_clean', 500)->nullable();
            $table->longText('teks_clean')->nullable();
            $table->unsignedInteger('jumlah_kata')->default(0);
            $table->unsignedSmallInteger('estimasi_waktu_baca_menit')->default(1);
            $table->unsignedSmallInteger('panjang_judul')->default(0);
            $table->unsignedSmallInteger('jumlah_tags')->default(0);
            $table->text('ringkasan')->nullable();
            $table->string('label_aturan', 100)->nullable();
            $table->boolean('yakin_aturan')->default(false)->index();
            $table->integer('skor_teratas')->default(0);
            $table->integer('skor_head')->default(0);
            $table->string('penyakit_utama', 100)->nullable();
            $table->string('label_manual', 100)->nullable();
            $table->string('label_latih', 100)->nullable()->index();
            $table->string('label_ml', 100)->nullable();
            $table->decimal('kepercayaan_ml', 6, 4)->nullable();
            $table->string('label_ml_dipakai', 100)->nullable();
            $table->string('label_final', 100)->nullable()->index();
            $table->string('sumber_label', 30)->nullable();
            $table->boolean('perlu_review')->default(false)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('training_articles');
    }
};
