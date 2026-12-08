<?php

declare(strict_types=1);

namespace App\Providers;

use App\Conectores\ConectorInterface;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Src\Pedidos\Pedidos\Domain\Contracts\ConectorLogisticoPort;
use Src\Pedidos\Pedidos\Domain\Contracts\NormalizadorDireccionPort;
use Src\Pedidos\Pedidos\Infrastructure\Adapters\GeminiNormalizadorAdapter;
use Src\Pedidos\Pedidos\Infrastructure\Adapters\ShippoConectorAdapter;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ConectorLogisticoPort::class, function ($app) {
            $proveedor = config('services.conector.proveedor', 'shippo');

            return match ($proveedor) {
                'shippo' => new ShippoConectorAdapter(),
                default => throw new \RuntimeException(
                    "Proveedor de conector '{$proveedor}' no soportado."
                ),
            };
        });

        $this->app->bind(ConectorInterface::class, function ($app) {
            return $app->make(ConectorLogisticoPort::class);
        });

        $this->app->bind(NormalizadorDireccionPort::class, function ($app) {
            return new GeminiNormalizadorAdapter();
        });
    }

    public function boot(): void
    {
        Date::use(CarbonImmutable::class);
        Model::shouldBeStrict(! $this->app->environment('production'));

        // 1. TOKENS: 5 solicitudes por minuto por IP.
        RateLimiter::for('tokens', function (Request $request) {
            return Limit::perMinute(5)
                ->by('tokens:' . $request->ip())
                ->response(function (Request $request, array $headers) {
                    return response()->json([
                        'error' => [
                            'codigo' => 'limite_excedido',
                            'mensaje' => 'Demasiados intentos. Intente mas tarde.',
                            'detalles' => [],
                        ],
                    ], 429, $headers);
                });
        });

        // 2. API: 60 solicitudes por minuto por token.
        RateLimiter::for('api', function (Request $request) {
            $identificador = $request->bearerToken()
                ?: 'ip:' . ($request->ip() ?? 'desconocida');

            return Limit::perMinute(60)
                ->by('api:' . hash('sha256', $identificador))
                ->response(function (Request $request, array $headers) {
                    return response()->json([
                        'error' => [
                            'codigo' => 'limite_excedido',
                            'mensaje' => 'Limite de solicitudes de API excedido.',
                            'detalles' => [],
                        ],
                    ], 429, $headers);
                });
        });

        // 3. WEBHOOKS: 120 solicitudes por minuto por IP.
        RateLimiter::for('webhooks', function (Request $request) {
            return Limit::perMinute(120)
                ->by('webhooks:' . ($request->ip() ?? 'desconocida'))
                ->response(function (Request $request, array $headers) {
                    return response()->json([
                        'error' => [
                            'codigo' => 'limite_excedido',
                            'mensaje' => 'Limite de webhooks excedido.',
                            'detalles' => [],
                        ],
                    ], 429, $headers);
                });
        });

        // 4. PERMISOS: solo administrador ejecuta reconciliaciones.
        Gate::define('ejecutar-reconciliacion', function (User $usuario): bool {
            return $usuario->esAdministrador();
        });

        // 5. PERMISOS: operador y administrador acceden al panel.
        Gate::define('ver-panel', function (User $usuario): bool {
            return in_array(
                $usuario->role,
                ['operador', 'administrador'],
                true
            );
        });

        // 6. MIGRACIONES EN PGSQL: usar rol administrador (dueño) y restaurar rol de aplicación al finalizar.
        if ($this->app->runningInConsole()) {
            $comandosMigracion = [
                'migrate',
                'migrate:fresh',
                'migrate:refresh',
                'migrate:reset',
                'migrate:rollback',
                'migrate:install',
                'db:wipe',
            ];
            $conexionOriginal = null;
            $profundidad = 0;

            Event::listen(CommandStarting::class, function (CommandStarting $event) use ($comandosMigracion, &$conexionOriginal, &$profundidad): void {
                if (! in_array($event->command, $comandosMigracion, true)) {
                    return;
                }

                $profundidad++;

                if (
                    $profundidad === 1
                    && DB::getDefaultConnection() === 'pgsql'
                    && empty($event->input->getOption('database'))
                    && filled(config('database.connections.pgsql_admin.username'))
                ) {
                    $conexionOriginal = 'pgsql';
                    DB::setDefaultConnection('pgsql_admin');
                }
            });

            Event::listen(CommandFinished::class, function (CommandFinished $event) use ($comandosMigracion, &$conexionOriginal, &$profundidad): void {
                if (! in_array($event->command, $comandosMigracion, true)) {
                    return;
                }

                $profundidad = max(0, $profundidad - 1);

                if ($profundidad === 0 && $conexionOriginal !== null) {
                    DB::setDefaultConnection($conexionOriginal);
                    $conexionOriginal = null;
                }
            });
        }
    }
}
