<?php

use App\Modules\Programmes\Http\Controllers\DonorController;
use App\Modules\Programmes\Http\Controllers\GrantController;
use App\Modules\Programmes\Http\Controllers\ProjectController;
use Illuminate\Support\Facades\Route;

// Donors and grants (before projects/{project}/{transition} so nothing is read as a transition).
Route::get('grants', [GrantController::class, 'index'])->name('grants.index');
Route::get('grants/create', [GrantController::class, 'create'])->name('grants.create');
Route::post('grants', [GrantController::class, 'store'])->name('grants.store');
Route::get('grants/{grant}', [GrantController::class, 'show'])->name('grants.show');
Route::get('grants/{grant}/edit', [GrantController::class, 'edit'])->name('grants.edit');
Route::put('grants/{grant}', [GrantController::class, 'update'])->name('grants.update');
Route::post('grants/{grant}/allocations', [GrantController::class, 'allocate'])->name('grants.allocate');
Route::delete('grants/{grant}/allocations/{project}', [GrantController::class, 'removeAllocation'])->name('grants.allocations.destroy');
Route::post('grants/{grant}/reports', [GrantController::class, 'storeReport'])->name('grants.reports.store');
Route::post('grant-reports/{report}/submit', [GrantController::class, 'submitReport'])->name('grants.reports.submit');
Route::delete('grant-reports/{report}', [GrantController::class, 'destroyReport'])->name('grants.reports.destroy');
Route::get('donors', [DonorController::class, 'index'])->name('donors.index');
Route::post('donors', [DonorController::class, 'store'])->name('donors.store');
Route::put('donors/{donor}', [DonorController::class, 'update'])->name('donors.update');

Route::post('projects/{project}/targets', [ProjectController::class, 'targets'])->name('projects.targets');
Route::resource('projects', ProjectController::class)->except('destroy');
Route::post('projects/{project}/{transition}', [ProjectController::class, 'transition'])
    ->whereIn('transition', ['approve', 'activate', 'start-closing', 'close', 'cancel'])
    ->name('projects.transition');
