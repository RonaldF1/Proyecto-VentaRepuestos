<?php

declare(strict_types=1);

namespace Src\Reconciliacion\Infrastructure\Providers;

use Illuminate\Support\ServiceProvider;
use Src\Reconciliacion\Application\ReconciliadorService;
use Src\Reconciliacion\Domain\Contracts\ActualizadorExistenciasPort;
use Src\Reconciliacion\Domain\Contracts\InventarioHeredadoPort;
use Src\Reconciliacion\Domain\Contracts\ReconciliacionRepositoryPort;
use Src\Reconciliacion\Domain\Contracts\ReconciliadorIaPort;
use Src\Reconciliacion\Domain\Servicios\ValidadorEsquemaReconciliacion;
use Src\Reconciliacion\Infrastructure\Adapters\GeminiReconciliadorAdapter;
use Src\Reconciliacion\Infrastructure\Adapters\SoapInventarioAdapter;
use Src\Reconciliacion\Infrastructure\Adapters\WooCommerceExistenciasAdapter;
use Src\Reconciliacion\Infrastructure\Persistence\EloquentReconciliacionRepository;

final class ReconciliacionServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ReconciliacionRepositoryPort::class, EloquentReconciliacionRepository::class);

        $this->app->bind(InventarioHeredadoPort::class, function (): InventarioHeredadoPort {
            return new SoapInventarioAdapter(
                (string) config('services.heredado.url', 'http://127.0.0.1:8081/index.php'),
                (int) config('services.heredado.timeout', 10),
            );
        });

        $this->app->bind(ReconciliadorIaPort::class, function (): ReconciliadorIaPort {
            return new GeminiReconciliadorAdapter();
        });

        $this->app->bind(ActualizadorExistenciasPort::class, function (): ActualizadorExistenciasPort {
            return new WooCommerceExistenciasAdapter();
        });

        $this->app->singleton(ValidadorEsquemaReconciliacion::class);

        $this->app->bind(ReconciliadorService::class, function ($app): ReconciliadorService {
            $valor = config('services.reconciliacion.umbral_confianza', 0.85);
            $umbral = is_numeric($valor) ? max(0.0, min(1.0, (float) $valor)) : 0.85;

            return new ReconciliadorService(
                $app->make(InventarioHeredadoPort::class),
                $app->make(ReconciliadorIaPort::class),
                $app->make(ActualizadorExistenciasPort::class),
                $app->make(ValidadorEsquemaReconciliacion::class),
                $app->make(ReconciliacionRepositoryPort::class),
                $umbral,
            );
        });
    }
}
