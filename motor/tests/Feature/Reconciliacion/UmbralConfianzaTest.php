<?php

declare(strict_types=1);

// Prueba 4.6.1.c — Una propuesta con confianza menor que 0,85 queda pendiente
// y no cambia las existencias. El valor exacto del umbral si se aplica.

use Illuminate\Foundation\Testing\RefreshDatabase;
use Src\Catalogo\Productos\Infrastructure\Persistence\Models\ProductoModel;
use Src\Reconciliacion\Application\ReconciliadorService;
use Src\Reconciliacion\Domain\Servicios\ValidadorEsquemaReconciliacion;
use Src\Reconciliacion\Infrastructure\Persistence\Models\ReconciliacionModel;
use Tests\Support\Reconciliacion\ExistenciasFalsas;
use Tests\Support\Reconciliacion\IaFalsa;
use Tests\Support\Reconciliacion\InventarioFalso;

uses(RefreshDatabase::class);

function productoParaUmbral(): ProductoModel
{
    return ProductoModel::create([
        'id_tienda' => 502,
        'sku' => 'CAF-Umbral',
        'nombre' => 'Cafe de prueba',
        'tipo' => 'simple',
        'precio' => 5000,
        'existencias' => 10,
        'categorias' => ['Cafe'],
        'campo_propio_nombre' => 'numero_parte_oem',
        'campo_propio_valor' => null,
        'sincronizado_en' => now(),
    ]);
}

function articuloSinSku(): array
{
    return [
        'codigo' => 'OLD-999',
        'descripcion' => 'CAFE VIEJO MOLIDO',
        'categoria' => 'CAF-MOL',
        'existencias' => 99,
        'bodega' => 'BOD-CENTRAL',
    ];
}

function servicioDeUmbral(ProductoModel $producto, float $confianza, ExistenciasFalsas $existencias): ReconciliadorService
{
    return new ReconciliadorService(
        new InventarioFalso([articuloSinSku()]),
        new IaFalsa([
            'codigo_articulo' => 'OLD-999',
            'id_producto' => (int) $producto->id,
            'confianza' => $confianza,
            'justificacion' => 'Propuesta de prueba.',
        ]),
        $existencias,
        new ValidadorEsquemaReconciliacion(),
    );
}

it('una propuesta con confianza menor que 0.85 queda pendiente y no cambia las existencias', function () {
    $producto = productoParaUmbral();
    $existencias = new ExistenciasFalsas();

    $resumen = servicioDeUmbral($producto, 0.84, $existencias)->ejecutar();

    expect($resumen['pendientes'])->toBe(1)
        ->and($resumen['aplicadas'])->toBe(0)
        ->and($existencias->llamadas)->toBe([]);

    $registro = ReconciliacionModel::query()->sole();

    expect($registro->estado)->toBe('pendiente')
        ->and($registro->origen)->toBe('ia')
        ->and($registro->confianza)->toBe(0.84)
        ->and($registro->existencias_anteriores)->toBeNull()
        ->and($registro->existencias_nuevas)->toBe(99);

    $this->assertDatabaseHas('productos', [
        'id' => $producto->id,
        'existencias' => 10,
    ]);
});

it('una propuesta con confianza exactamente en el umbral 0.85 si se aplica', function () {
    $producto = productoParaUmbral();
    $existencias = new ExistenciasFalsas();

    $resumen = servicioDeUmbral($producto, 0.85, $existencias)->ejecutar();

    expect($resumen['aplicadas'])->toBe(1)
        ->and($resumen['pendientes'])->toBe(0)
        ->and($existencias->llamadas)->toBe([[502, 99]]);

    $this->assertDatabaseHas('reconciliaciones', [
        'codigo_articulo' => 'OLD-999',
        'estado' => 'aprobada',
        'confianza' => 0.85,
    ]);
});
