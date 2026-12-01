<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('classification_histories', function (Blueprint $table) {
            $table->id();
            $table->string('url', 700)->nullable();
            $table->string('input_mode', 20)->default('url');
            $table->string('sumber_domain', 120)->nullable();
            $table->string('judul', 500)->nullable();
            $table->string('penulis', 150)->nullable();
            $table->string('tanggal_artikel', 50)->nullable();
            $table->longText('isi_artikel')->nullable();
            $table->longText('teks_clean')->nullable();
            $table->string('predicted_label', 100)->nullable()->index();
            $table->decimal('confidence', 6, 4)->nullable();
            $table->string('rule_label', 100)->nullable();
            $table->boolean('rule_confident')->default(false);
            $table->string('ml_label', 100)->nullable();
            $table->string('metode', 50)->nullable();
            $table->string('penyakit_utama', 100)->nullable();
            $table->json('probabilities_json')->nullable();
            $table->json('penyakit_terdeteksi_json')->nullable();
            $table->json('top_keywords_json')->nullable();
            $table->unsignedInteger('jumlah_kata')->default(0);
            $table->unsignedSmallInteger('estimasi_waktu_baca_menit')->default(1);
            $table->string('status', 20)->default('success')->index();
            $table->text('error_message')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('classification_histories');
    }
};
