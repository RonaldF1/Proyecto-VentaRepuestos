<?php

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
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
        $middleware->redirectTo(
            guests: '/panel/login',
            users: '/panel'
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(function (Request $request, \Throwable $e): bool {
            return $request->is('api/*') || $request->expectsJson();
        });

        // 401: No autenticado o token inválido.
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'error' => [
                        'codigo' => 'no_autenticado',
                        'mensaje' => 'No autenticado o token inválido.',
                        'detalles' => [],
                    ],
                ], 401);
            }
        });

        // 403: Permiso denegado.
        $exceptions->render(function (AuthorizationException|AccessDeniedHttpException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'error' => [
                        'codigo' => 'prohibido',
                        'mensaje' => 'No tiene permisos para realizar esta acción.',
                        'detalles' => [],
                    ],
                ], 403);
            }
        });

        // 404: Ruta inexistente o método HTTP no permitido.
        $exceptions->render(function (NotFoundHttpException|MethodNotAllowedHttpException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'error' => [
                        'codigo' => 'no_encontrado',
                        'mensaje' => 'La ruta no existe.',
                        'detalles' => [],
                    ],
                ], 404);
            }
        });

        // 422: Errores de validación.
        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'error' => [
                        'codigo' => 'validacion_fallida',
                        'mensaje' => 'Los datos enviados no son válidos.',
                        'detalles' => $e->errors(),
                    ],
                ], 422);
            }
        });

        // 429: Límite de solicitudes excedido (conserva Retry-After).
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'error' => [
                        'codigo' => 'limite_excedido',
                        'mensaje' => 'Demasiadas solicitudes. Intente más tarde.',
                        'detalles' => [],
                    ],
                ], 429, $e->getHeaders());
            }
        });

        // Otros errores HTTP explícitos.
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'error' => [
                        'codigo' => 'error_http',
                        'mensaje' => $e->getMessage() ?: 'Error en la solicitud.',
                        'detalles' => [],
                    ],
                ], $e->getStatusCode(), $e->getHeaders());
            }
        });

        // 500: Errores internos reales en producción.
        $exceptions->render(function (\Throwable $e, Request $request) {
            if (! config('app.debug') && ($request->is('api/*') || $request->expectsJson())) {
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