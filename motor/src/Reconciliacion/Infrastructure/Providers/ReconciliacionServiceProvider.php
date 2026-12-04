<?php

declare(strict_types=1);

namespace Src\Reconciliacion\Infrastructure\Providers;

use Illuminate\Support\ServiceProvider;
use Src\Reconciliacion\Domain\Contracts\ActualizadorExistenciasPort;
use Src\Reconciliacion\Domain\Contracts\InventarioHeredadoPort;
use Src\Reconciliacion\Domain\Contracts\ReconciliadorIaPort;
use Src\Reconciliacion\Domain\Servicios\ValidadorEsquemaReconciliacion;
use Src\Reconciliacion\Infrastructure\Adapters\GeminiReconciliadorAdapter;
use Src\Reconciliacion\Infrastructure\Adapters\SoapInventarioAdapter;
use Src\Reconciliacion\Infrastructure\Adapters\WooCommerceExistenciasAdapter;

final class ReconciliacionServiceProvider extends ServiceProvider
{
    public function register(): void
    {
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
    }
}
