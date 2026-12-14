<?php

use App\Http\Controllers\AdminLoginController;
use App\Http\Controllers\OfficialRaffleController;
use App\Http\Controllers\RaffleController;
use App\Http\Controllers\SpecialDrawController;
use Illuminate\Support\Facades\Route;

// Public Registration
Route::get('/', [RaffleController::class, 'registrationView'])->name('registration.view');
Route::get('/search-participant', [RaffleController::class, 'searchParticipant'])->name('participant.search');
Route::post('/register-participant', [RaffleController::class, 'registerParticipant'])->name('participant.register');

Route::redirect('/login', '/admin/login');
Route::get('/admin/login', [AdminLoginController::class, 'create'])->name('login');
Route::post('/admin/login', [AdminLoginController::class, 'store'])->middleware('throttle:5,1')->name('admin.login.store');

// Admin Controls
Route::prefix('admin')->name('admin.')->middleware(['auth', 'can:access-admin'])->group(function () {
    Route::post('/logout', [AdminLoginController::class, 'destroy'])->name('logout');
    Route::get('/', [RaffleController::class, 'dashboard'])->name('dashboard');
    Route::get('/special-draws', [SpecialDrawController::class, 'index'])->name('special-draws.index');
    Route::post('/special-draws', [SpecialDrawController::class, 'store'])->name('special-draws.store');
    Route::get('/special-draws/{id}', [SpecialDrawController::class, 'show'])->whereNumber('id')->name('special-draws.show');
    Route::post('/upload-csv', [RaffleController::class, 'uploadCSV'])->name('upload-csv');
    Route::get('/employee-template', [RaffleController::class, 'downloadTemplate'])->name('employee-template');
    Route::get('/employees/{id}/edit', [RaffleController::class, 'editEmployee'])->whereNumber('id')->name('employees.edit');
    Route::put('/employees/{id}', [RaffleController::class, 'updateEmployee'])->whereNumber('id')->name('employees.update');
    Route::get('/raffle/settings', [OfficialRaffleController::class, 'settings'])->name('raffle.settings');
    Route::post('/raffle/prizes', [OfficialRaffleController::class, 'savePrize'])->name('raffle.prizes.store');
    Route::put('/raffle/prizes/{id}', [OfficialRaffleController::class, 'savePrize'])->name('raffle.prizes.update');
    Route::put('/raffle/prizes/{id}/quantity', [OfficialRaffleController::class, 'updatePrizeQuantity'])->name('raffle.prizes.quantity');
    Route::delete('/raffle/prizes/{id}', [OfficialRaffleController::class, 'deletePrize'])->name('raffle.prizes.delete');
    Route::post('/raffle/quotas', [OfficialRaffleController::class, 'saveQuotas'])->name('raffle.quotas');
    Route::post('/raffle/lock', [OfficialRaffleController::class, 'lock'])->name('raffle.lock');
    Route::get('/raffle/draw', [OfficialRaffleController::class, 'screen'])->name('raffle.screen');
    Route::get('/raffle/candidates', [OfficialRaffleController::class, 'candidates'])->name('raffle.candidates');
    Route::post('/raffle/start', [OfficialRaffleController::class, 'start'])->name('raffle.start');
    Route::post('/raffle/reset-winners', [OfficialRaffleController::class, 'resetWinners'])->name('raffle.reset-winners');
    Route::post('/raffle/reset-checkins', [OfficialRaffleController::class, 'resetCheckins'])->name('raffle.reset-checkins');
    Route::post('/raffle/draw', [OfficialRaffleController::class, 'draw'])->name('raffle.draw');
    Route::get('/raffle/audit', [OfficialRaffleController::class, 'audit'])->name('raffle.audit');
});
