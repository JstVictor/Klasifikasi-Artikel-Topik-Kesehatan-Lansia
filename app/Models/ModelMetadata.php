<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ModelMetadata extends Model
{
    protected $table = 'model_metadata';

    protected $fillable = [
        'model_name',
        'training_count',
        'total_dataset_count',
        'vocabulary_size',
        'classes_count',
        'cv_accuracy',
        'cv_macro_f1',
        'training_duration_sec',
        'class_distribution_json',
        'metrics_json',
        'trained_at',
    ];

    protected $casts = [
        'cv_accuracy' => 'float',
        'cv_macro_f1' => 'float',
        'training_duration_sec' => 'float',
        'class_distribution_json' => 'array',
        'metrics_json' => 'array',
        'trained_at' => 'datetime',
    ];
}
