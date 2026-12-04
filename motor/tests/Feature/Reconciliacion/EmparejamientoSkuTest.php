<?php

declare(strict_types=1);

// Prueba 4.6.1.b — Un articulo con codigo igual a un SKU se empareja sin
// llamar al modelo.

use Illuminate\Foundation\Testing\RefreshDatabase;
use Src\Catalogo\Productos\Infrastructure\Persistence\Models\ProductoModel;
use Src\Reconciliacion\Application\ReconciliadorService;
use Src\Reconciliacion\Domain\Servicios\ValidadorEsquemaReconciliacion;
use Src\Reconciliacion\Infrastructure\Persistence\Models\ReconciliacionModel;
use Tests\Support\Reconciliacion\ExistenciasFalsas;
use Tests\Support\Reconciliacion\IaFalsa;
use Tests\Support\Reconciliacion\InventarioFalso;

uses(RefreshDatabase::class);

it('un articulo con codigo igual a un SKU se empareja sin llamar al modelo', function () {
    $producto = ProductoModel::create([
        'id_tienda' => 501,
        'sku' => 'CAF-TAR',
        'nombre' => 'Cafe Tarrazu',
        'tipo' => 'simple',
        'precio' => 4500,
        'existencias' => 10,
        'categorias' => ['Cafe'],
        'campo_propio_nombre' => 'numero_parte_oem',
        'campo_propio_valor' => null,
        'sincronizado_en' => now(),
    ]);

    $ia = new IaFalsa(); // Si se llama, lanza LogicException y la prueba falla.
    $existencias = new ExistenciasFalsas();

    $servicio = new ReconciliadorService(
        new InventarioFalso([[
            'codigo' => 'CAF-TAR',
            'descripcion' => 'CAFE TARRAZU GRANO 250G',
            'categoria' => 'CAF-GR',
            'existencias' => 42,
            'bodega' => 'BOD-CENTRAL',
        ]]),
        $ia,
        $existencias,
        new ValidadorEsquemaReconciliacion(),
    );

    $resumen = $servicio->ejecutar();

    expect($resumen['por_sku'])->toBe(1)
        ->and($resumen['propuestas_ia'])->toBe(0)
        ->and($resumen['aplicadas'])->toBe(1)
        ->and($ia->llamadas)->toBe(0)
        ->and($existencias->llamadas)->toBe([[501, 42]]);

    $registro = ReconciliacionModel::query()->sole();

    expect($registro->estado)->toBe('aprobada')
        ->and($registro->origen)->toBe('sku')
        ->and($registro->id_producto)->toBe((int) $producto->id)
        ->and($registro->existencias_anteriores)->toBe(10)
        ->and($registro->existencias_nuevas)->toBe(42);

    $this->assertDatabaseHas('productos', [
        'id' => $producto->id,
        'existencias' => 42,
    ]);
});
