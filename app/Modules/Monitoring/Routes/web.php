<?php

use App\Modules\Monitoring\Http\Controllers\MonitoringController;
use Illuminate\Support\Facades\Route;

Route::get('monitoring', [MonitoringController::class, 'index'])->name('monitoring.index');
Route::post('distributions/{distribution}/pdm', [MonitoringController::class, 'store'])->name('monitoring.store');
Route::get('monitoring/interviews/{interview}', [MonitoringController::class, 'interview'])->name('monitoring.interview');
Route::post('monitoring/interviews/{interview}', [MonitoringController::class, 'record'])->name('monitoring.record');
Route::get('monitoring/{survey}', [MonitoringController::class, 'show'])->name('monitoring.show');
Route::post('monitoring/{survey}/close', [MonitoringController::class, 'close'])->name('monitoring.close');
