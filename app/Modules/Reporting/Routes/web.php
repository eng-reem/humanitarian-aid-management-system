<?php

use App\Modules\Reporting\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('dashboard', DashboardController::class)->name('dashboard');
Route::get('exports/households', [\App\Modules\Reporting\Http\Controllers\ExportController::class, 'households'])->name('exports.households');
Route::get('exports/distributions/{distribution}/recipients', [\App\Modules\Reporting\Http\Controllers\ExportController::class, 'recipients'])->name('exports.recipients');
Route::get('exports/feedback', [\App\Modules\Reporting\Http\Controllers\ExportController::class, 'feedback'])->name('exports.feedback');
Route::get('map', \App\Modules\Reporting\Http\Controllers\MapController::class)->name('map');
Route::get('projects/{project}/report', \App\Modules\Reporting\Http\Controllers\ProjectReportController::class)->name('projects.report');
