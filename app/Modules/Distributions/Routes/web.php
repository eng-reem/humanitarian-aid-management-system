<?php

use App\Modules\Distributions\Http\Controllers\DistributionController;
use Illuminate\Support\Facades\Route;

Route::get('distributions', [DistributionController::class, 'index'])->name('distributions.index');
Route::get('projects/{project}/distributions/create', [DistributionController::class, 'create'])->name('distributions.create');
Route::post('projects/{project}/distributions', [DistributionController::class, 'store'])->name('distributions.store');
Route::get('distributions/{distribution}', [DistributionController::class, 'show'])->name('distributions.show');
Route::post('distributions/{distribution}/generate-list', [DistributionController::class, 'generate'])->name('distributions.generate');
Route::get('distributions/{distribution}/offline', [\App\Modules\Distributions\Http\Controllers\OfflineController::class, 'pack'])->name('distributions.offline');
Route::post('distributions/{distribution}/offline/sync', [\App\Modules\Distributions\Http\Controllers\OfflineController::class, 'sync'])->middleware('throttle:30,1')->name('distributions.offline.sync');
Route::post('distributions/{distribution}/{transition}', [DistributionController::class, 'transition'])
    ->whereIn('transition', ['start', 'close', 'cancel'])->name('distributions.transition');
Route::post('distributions/{distribution}/recipients/{recipient}/receipt', [DistributionController::class, 'receipt'])->name('distributions.receipt');
Route::get('distributions/{distribution}/redeem', [DistributionController::class, 'redeemForm'])->name('distributions.redeem.form');
Route::post('distributions/{distribution}/redeem', [DistributionController::class, 'redeem'])->middleware('throttle:60,1')->name('distributions.redeem');
Route::get('distributions/{distribution}/vouchers', [DistributionController::class, 'vouchers'])->name('distributions.vouchers');
