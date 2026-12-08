<?php

declare(strict_types=1);

use Tests\Support\RefreshDatabaseAsOwner;
use Src\Catalogo\Productos\Infrastructure\Persistence\Models\ProductoModel;
use Src\Reconciliacion\Application\ReconciliadorService;
use Src\Reconciliacion\Domain\Contracts\ActualizadorExistenciasPort;
use Src\Reconciliacion\Domain\Contracts\InventarioHeredadoPort;
use Src\Reconciliacion\Domain\Contracts\ReconciliadorIaPort;
use Src\Reconciliacion\Domain\Servicios\ValidadorEsquemaReconciliacion;
use Src\Reconciliacion\Infrastructure\Persistence\Models\ReconciliacionModel;

uses(RefreshDatabaseAsOwner::class);

it('omite articulos con existencias invalidas y no aplica stock cero', function () {
    $producto = ProductoModel::create([
        'id_tienda' => 100,
        'sku' => 'BAT-001',
        'nombre' => 'Bateria',
        'tipo' => 'simple',
        'precio' => 100,
        'existencias' => 5,
        'categorias' => ['Baterias'],
        'campo_propio_nombre' => 'numero_parte_oem',
        'campo_propio_valor' => null,
        'sincronizado_en' => now(),
    ]);

    $inventario = new class implements InventarioHeredadoPort {
        public function listarInventario(): array
        {
            return [[
                'codigo' => 'BAT-001',
                'descripcion' => 'Bateria',
                'categoria' => 'Baterias',
                'existencias' => 'abc',
                'bodega' => 'B1',
            ]];
        }
    };

    $ia = new class implements ReconciliadorIaPort {
        public function proponer(array $articulo, array $candidatos): array
        {
            throw new RuntimeException('No deberia llamarse.');
        }
    };

    $existencias = new class implements ActualizadorExistenciasPort {
        public int $llamadas = 0;

        public function actualizarExistencias(int $idTienda, int $existencias): void
        {
            $this->llamadas++;
        }
    };

    $servicio = new ReconciliadorService($inventario, $ia, $existencias, new ValidadorEsquemaReconciliacion());
    $resumen = $servicio->ejecutar(1);

    expect($resumen['aplicadas'])->toBe(0)
        ->and($resumen['errores'])->toBe(1)
        ->and($resumen['pendientes'])->toBe(0)
        ->and($existencias->llamadas)->toBe(0)
        ->and(ReconciliacionModel::count())->toBe(0);

    $producto->refresh();
    expect($producto->existencias)->toBe(5);
});
