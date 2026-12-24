<?php

use App\Modules\Distributions\Http\Controllers\Api\DistributionApiController;
use Illuminate\Support\Facades\Route;

Route::apiResource('distributions', DistributionApiController::class)->except('destroy');
Route::post('distributions/{distribution}/generate-list', [DistributionApiController::class, 'generate'])->name('distributions.generate');
Route::post('distributions/{distribution}/{transition}', [DistributionApiController::class, 'transition'])
    ->whereIn('transition', ['start', 'close', 'cancel'])->name('distributions.transition');
Route::get('distributions/{distribution}/recipients', [DistributionApiController::class, 'recipients'])->name('distributions.recipients');
Route::post('distributions/{distribution}/redeem', [DistributionApiController::class, 'redeem'])->middleware('throttle:60,1')->name('distributions.redeem');
