<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\TokenController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {

    // Publica: obtener tokens, limitada a 5 por minuto.
    Route::post('/tokens', [TokenController::class, 'store'])
        ->middleware('throttle:tokens');

    // Pedidos y webhook: cada ruta tiene su propia seguridad.
    require base_path('src/Pedidos/Pedidos/Infrastructure/Http/routes.php');

    // Rutas privadas: requieren token y limite de 60/min.
    Route::middleware(['auth:sanctum', 'throttle:api'])
        ->group(function (): void {

            require base_path('src/Catalogo/Productos/Infrastructure/Http/routes.php');

            require base_path('src/Integracion/Bitacora/Infrastructure/Http/routes.php');

            require base_path('src/Reconciliacion/Infrastructure/Http/routes.php');
        });
});
