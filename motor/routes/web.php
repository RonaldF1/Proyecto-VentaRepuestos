<?php

declare(strict_types=1);

use App\Http\Controllers\PanelController;
use Illuminate\Support\Facades\Route;

Route::get('/panel/login', [PanelController::class, 'showLogin'])
    ->middleware('guest')
    ->name('login');

Route::post('/panel/login', [PanelController::class, 'login'])
    ->middleware(['guest', 'throttle:5,1'])
    ->name('panel.login');

Route::middleware(['auth', 'can:ver-panel'])->group(function (): void {
    Route::get('/panel', [PanelController::class, 'index'])
        ->name('panel.index');

    Route::post('/panel/logout', [PanelController::class, 'logout'])
        ->name('panel.logout');
});
