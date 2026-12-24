<?php

use App\Modules\Feedback\Http\Controllers\Api\FeedbackApiController;
use Illuminate\Support\Facades\Route;

Route::post('feedback-cases', [FeedbackApiController::class, 'store'])->middleware('throttle:30,1')->name('feedback.store');
