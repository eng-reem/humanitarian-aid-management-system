<?php

use App\Modules\Core\Http\Controllers\Api\TokenController;
use Illuminate\Support\Facades\Route;

Route::get('me', [TokenController::class, 'me'])->name('me');
Route::delete('auth/tokens/current', [TokenController::class, 'destroy'])->name('tokens.destroy');
