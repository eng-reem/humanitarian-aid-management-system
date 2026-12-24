<?php

use App\Modules\Messaging\Http\Controllers\MessageController;
use Illuminate\Support\Facades\Route;

Route::get('messages', [MessageController::class, 'index'])->name('messages.index');
Route::post('distributions/{distribution}/sms', [MessageController::class, 'bulk'])->middleware('throttle:10,1')->name('messages.bulk');
Route::post('distributions/{distribution}/recipients/{recipient}/sms', [MessageController::class, 'resend'])->middleware('throttle:30,1')->name('messages.resend');
