<?php

use App\Modules\DataQuality\Http\Controllers\DataQualityController;
use Illuminate\Support\Facades\Route;

Route::get('data-quality', [DataQualityController::class, 'index'])->name('data-quality.index');
Route::get('data-quality/duplicates', [DataQualityController::class, 'duplicates'])->name('data-quality.duplicates');
Route::post('data-quality/duplicates/scan', [DataQualityController::class, 'scan'])->name('data-quality.scan');
Route::post('data-quality/duplicates/{candidate}', [DataQualityController::class, 'decide'])->name('data-quality.decide');
