<?php

use App\Modules\Reporting\Http\Controllers\Api\KpiApiController;
use Illuminate\Support\Facades\Route;

Route::get('kpis/summary', [KpiApiController::class, 'summary'])->name('kpis.summary');
