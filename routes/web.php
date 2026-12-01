<?php

use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\ClassifierController;
use App\Http\Controllers\TrainingDataController;
use Illuminate\Support\Facades\Route;

Route::get('/', [ClassifierController::class, 'index'])->name('home');
Route::post('/classify', [ClassifierController::class, 'classify'])->name('classify');
Route::get('/history', [ClassifierController::class, 'history'])->name('history');
Route::delete('/history/{history}', [ClassifierController::class, 'destroyHistory'])->name('history.destroy');

Route::get('/training-data', [TrainingDataController::class, 'index'])->name('training.index');
Route::post('/training-data', [TrainingDataController::class, 'store'])->name('training.store');
Route::get('/training-data/{article}', [TrainingDataController::class, 'show'])->name('training.show');
Route::patch('/training-data/{article}/label', [TrainingDataController::class, 'updateLabel'])->name('training.update-label');
Route::post('/training-data/retrain', [TrainingDataController::class, 'retrain'])->name('training.retrain');

Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics.index');
Route::get('/analytics/data', [AnalyticsController::class, 'data'])->name('analytics.data');
