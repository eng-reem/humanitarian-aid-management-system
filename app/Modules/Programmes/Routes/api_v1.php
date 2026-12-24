<?php

use App\Modules\Programmes\Http\Controllers\Api\GrantApiController;
use App\Modules\Programmes\Http\Controllers\Api\ProjectApiController;
use Illuminate\Support\Facades\Route;

Route::get('donors', [GrantApiController::class, 'donors'])->name('donors.index');
Route::post('donors', [GrantApiController::class, 'storeDonor'])->name('donors.store');
Route::get('donors/{donor}', [GrantApiController::class, 'showDonor'])->name('donors.show');
Route::patch('donors/{donor}', [GrantApiController::class, 'updateDonor'])->name('donors.update');
Route::get('grants', [GrantApiController::class, 'index'])->name('grants.index');
Route::post('grants', [GrantApiController::class, 'store'])->name('grants.store');
Route::get('grants/{grant}', [GrantApiController::class, 'show'])->name('grants.show');
Route::patch('grants/{grant}', [GrantApiController::class, 'update'])->name('grants.update');
Route::get('grants/{grant}/allocations', [GrantApiController::class, 'allocations'])->name('grants.allocations.index');
Route::post('grants/{grant}/allocations', [GrantApiController::class, 'allocate'])->name('grants.allocations.store');
Route::apiResource('projects', ProjectApiController::class)->except('destroy');
Route::post('projects/{project}/{transition}', [ProjectApiController::class, 'transition'])
    ->whereIn('transition', ['approve', 'activate', 'start-closing', 'close', 'cancel'])
    ->name('projects.transition');
