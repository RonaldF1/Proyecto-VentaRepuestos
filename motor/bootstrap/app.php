<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        \Src\Catalogo\Productos\Infrastructure\Console\SincronizarProductosCommand::class,
        \Src\Reconciliacion\Infrastructure\Console\ReconciliarCommand::class,
    ])
    ->withMiddleware(function (Middleware $middleware): void {

        // Redirigir visitantes sin sesión al login del panel.
        // Si ya iniciaron sesión, enviarlos al panel.
        $middleware->redirectTo(
            guests: '/panel/login',
            users: '/panel'
        );

    })
    ->withExceptions(function (Exceptions $exceptions): void {

        // Ruta inexistente: HTTP 404.
        $exceptions->render(function (
            NotFoundHttpException $e,
            Request $request
        ) {
            return response()->json([
                'error' => [
                    'codigo' => 'no_encontrado',
                    'mensaje' => 'La ruta no existe.',
                    'detalles' => [],
                ],
            ], 404);
        });

        // Método HTTP incorrecto: conservar contrato existente.
        $exceptions->render(function (
            MethodNotAllowedHttpException $e,
            Request $request
        ) {
            return response()->json([
                'error' => [
                    'codigo' => 'no_encontrado',
                    'mensaje' => 'La ruta no existe.',
                    'detalles' => [],
                ],
            ], 404);
        });

        // Errores internos en producción.
        $exceptions->render(function (
            \Throwable $e,
            Request $request
        ) {
            if (!config('app.debug')) {
                return response()->json([
                    'error' => [
                        'codigo' => 'error_interno',
                        'mensaje' => 'Ocurrió un error interno.',
                        'detalles' => [],
                    ],
                ], 500);
            }
        });

    })->create();
