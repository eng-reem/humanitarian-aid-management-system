<?php

use App\Modules\Beneficiaries\Http\Controllers\EnrolmentController;
use App\Modules\Beneficiaries\Http\Controllers\HouseholdController;
use App\Modules\Beneficiaries\Http\Controllers\HouseholdImportController;
use App\Modules\Beneficiaries\Http\Controllers\HouseholdMemberController;
use Illuminate\Support\Facades\Route;

// Bulk import (before the resource route, so "import" is not read as a household id).
Route::get('households/import', [HouseholdImportController::class, 'create'])->name('households.import.create');
Route::get('households/import/template', [HouseholdImportController::class, 'template'])->name('households.import.template');
Route::post('households/import', [HouseholdImportController::class, 'store'])->middleware('throttle:10,1')->name('households.import.store');
Route::get('households/import/{import}', [HouseholdImportController::class, 'show'])->name('households.import.show');
Route::post('households/import/{import}/confirm', [HouseholdImportController::class, 'confirm'])->name('households.import.confirm');
Route::post('households/import/{import}/discard', [HouseholdImportController::class, 'discard'])->name('households.import.discard');
Route::resource('households', HouseholdController::class)->except('destroy');
Route::post('households/{household}/reveal', [HouseholdController::class, 'reveal'])->middleware('throttle:30,1')->name('households.reveal');
Route::post('households/{household}/enrol', [HouseholdController::class, 'enrol'])->name('households.enrol');
Route::post('households/{household}/anonymise', [\App\Modules\Beneficiaries\Http\Controllers\HouseholdController::class, 'anonymise'])->name('households.anonymise');
Route::get('lookup', [\App\Modules\Beneficiaries\Http\Controllers\LookupController::class, 'page'])->name('lookup');
Route::post('lookup', [\App\Modules\Beneficiaries\Http\Controllers\LookupController::class, 'search'])->middleware('throttle:30,1')->name('lookup.search');
Route::get('enrolments', [EnrolmentController::class, 'index'])->name('enrolments.index');
Route::post('enrolments/{enrolment}/verify', [EnrolmentController::class, 'verify'])->name('enrolments.verify');
Route::post('enrolments/{enrolment}/decide', [EnrolmentController::class, 'decide'])->name('enrolments.decide');

// Household members (same controller for the web and the API).
Route::post('households/{household}/members', [HouseholdMemberController::class, 'store'])->name('households.members.store');
Route::put('households/{household}/members/{member}', [HouseholdMemberController::class, 'update'])->name('households.members.update');
Route::post('households/{household}/members/{member}/leave', [HouseholdMemberController::class, 'leave'])->name('households.members.leave');
Route::post('households/{household}/members/{member}/make-head', [HouseholdMemberController::class, 'makeHead'])->name('households.members.make-head');
Route::post('households/{household}/members/complete', [HouseholdMemberController::class, 'complete'])->name('households.members.complete');
