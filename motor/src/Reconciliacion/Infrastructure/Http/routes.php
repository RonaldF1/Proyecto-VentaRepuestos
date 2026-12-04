<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Src\Reconciliacion\Infrastructure\Http\Controllers\ReconciliacionController;

// TODO(B): envolver este grupo en ['auth:sanctum', 'throttle:api'] cuando la
// autenticacion por token este disponible. La persona A no depende de esos
// middleware para probar la reconciliacion.
Route::get('/reconciliaciones', [ReconciliacionController::class, 'index']);
Route::post('/reconciliaciones/ejecutar', [ReconciliacionController::class, 'ejecutar']);
Route::post('/reconciliaciones/{id}/aprobar', [ReconciliacionController::class, 'aprobar']);
Route::post('/reconciliaciones/{id}/rechazar', [ReconciliacionController::class, 'rechazar']);
Route::post('/reconciliaciones/{id}/revertir', [ReconciliacionController::class, 'revertir']);
