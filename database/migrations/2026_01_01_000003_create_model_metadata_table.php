<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('model_metadata', function (Blueprint $table) {
            $table->id();
            $table->string('model_name', 120);
            $table->unsignedInteger('training_count')->default(0);
            $table->unsignedInteger('total_dataset_count')->default(0);
            $table->unsignedInteger('vocabulary_size')->default(0);
            $table->unsignedTinyInteger('classes_count')->default(0);
            $table->decimal('cv_accuracy', 6, 4)->nullable();
            $table->decimal('cv_macro_f1', 6, 4)->nullable();
            $table->decimal('training_duration_sec', 8, 3)->nullable();
            $table->json('class_distribution_json')->nullable();
            $table->json('metrics_json')->nullable();
            $table->timestamp('trained_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('model_metadata');
    }
};
