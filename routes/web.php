<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Pos\PosController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/pos');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login']);
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
    Route::get('/password/change', [PasswordController::class, 'edit'])->name('password.change');
    Route::put('/password/change', [PasswordController::class, 'update']);
});

Route::middleware(['auth', 'ohon.ready'])->prefix('pos')->group(function () {
    Route::get('/', [PosController::class, 'select'])->name('pos.select');
    Route::get('/{campaign}/{center}', [PosController::class, 'screen'])->name('pos.screen');
    Route::post('/{campaign}/{center}/lookup', [PosController::class, 'lookup'])->name('pos.lookup');
    Route::post('/{campaign}/{center}/deliver', [PosController::class, 'deliver'])->name('pos.deliver');
});
