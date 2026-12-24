<?php

use App\Modules\Coordination\Http\Controllers\CoordinationController;
use Illuminate\Support\Facades\Route;

Route::get('coordination', [CoordinationController::class, 'index'])->name('coordination.index');
Route::get('coordination/export', [CoordinationController::class, 'export'])->name('coordination.export');
Route::post('coordination/imports', [CoordinationController::class, 'import'])->name('coordination.import');
Route::delete('coordination/imports/{import}', [CoordinationController::class, 'destroy'])->name('coordination.destroy');
