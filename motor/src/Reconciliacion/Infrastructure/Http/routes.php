<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Src\Reconciliacion\Infrastructure\Http\Controllers\ReconciliacionController;

// La autenticacion Sanctum y el limite de API
// se aplican desde routes/api.php.

// Consultar reconciliaciones.
Route::get('/reconciliaciones', [
    ReconciliacionController::class,
    'index'
]);

// Solo el administrador puede ejecutar la reconciliacion.
Route::post('/reconciliaciones/ejecutar', [
    ReconciliacionController::class,
    'ejecutar'
])->middleware('can:ejecutar-reconciliacion');

// Aprobar una propuesta.
Route::post('/reconciliaciones/{id}/aprobar', [
    ReconciliacionController::class,
    'aprobar'
]);

// Rechazar una propuesta.
Route::post('/reconciliaciones/{id}/rechazar', [
    ReconciliacionController::class,
    'rechazar'
]);

// Revertir una reconciliacion.
Route::post('/reconciliaciones/{id}/revertir', [
    ReconciliacionController::class,
    'revertir'
]);