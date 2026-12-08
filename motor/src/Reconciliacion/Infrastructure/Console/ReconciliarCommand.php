<?php

declare(strict_types=1);

namespace Src\Reconciliacion\Infrastructure\Console;

use Illuminate\Console\Command;
use Src\Reconciliacion\Application\ReconciliadorService;

/**
 * Ejecuta la misma reconciliacion que
 * POST /api/v1/reconciliaciones/ejecutar.
 */
final class ReconciliarCommand extends Command
{
    protected $signature = 'heredado:reconciliar';

    protected $description = 'Reconcilia el inventario del sistema heredado con los productos de la tienda';

    public function handle(ReconciliadorService $servicio): int
    {
        $resumen = $servicio->ejecutar();

        $this->table(
            ['Articulos', 'Por SKU', 'Propuestas IA', 'Aplicadas', 'Pendientes', 'Descartadas', 'Errores'],
            [[
                $resumen['articulos'],
                $resumen['por_sku'],
                $resumen['propuestas_ia'],
                $resumen['aplicadas'],
                $resumen['pendientes'],
                $resumen['descartadas'],
                $resumen['errores'],
            ]],
        );

        if (! $resumen['ejecutada']) {
            $this->error('No se pudo consultar el sistema heredado. Revisar la bitacora.');

            return self::FAILURE;
        }

        $this->info('Reconciliacion terminada. run_id: '.$resumen['run_id']);

        return ($resumen['errores'] ?? 0) > 0 ? self::FAILURE : self::SUCCESS;
    }
}
