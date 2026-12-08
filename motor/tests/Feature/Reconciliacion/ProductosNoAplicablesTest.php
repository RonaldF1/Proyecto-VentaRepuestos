<?php

declare(strict_types=1);

// Regla de aplicabilidad — solo los productos simples con existencias
// numericas se actualizan de forma automatica. Variables, agrupados y
// productos sin stock anterior quedan pendientes y no llaman a la tienda.

use Tests\Support\RefreshDatabaseAsOwner;
use Src\Catalogo\Productos\Infrastructure\Persistence\Models\ProductoModel;
use Src\Reconciliacion\Application\ReconciliadorService;
use Src\Reconciliacion\Domain\Servicios\ValidadorEsquemaReconciliacion;
use Src\Reconciliacion\Infrastructure\Persistence\Models\ReconciliacionModel;
use Tests\Support\Reconciliacion\ExistenciasFalsas;
use Tests\Support\Reconciliacion\IaFalsa;
use Tests\Support\Reconciliacion\InventarioFalso;

uses(RefreshDatabaseAsOwner::class);

function productoReglaAplicabilidad(string $sku, string $tipo, ?int $existencias): ProductoModel
{
    return ProductoModel::create([
        'id_tienda' => 601,
        'sku' => $sku,
        'nombre' => 'Producto '.$sku,
        'tipo' => $tipo,
        'precio' => 5000,
        'existencias' => $existencias,
        'categorias' => ['Cafe'],
        'campo_propio_nombre' => 'numero_parte_oem',
        'campo_propio_valor' => null,
        'sincronizado_en' => now(),
    ]);
}

/**
 * @param  array<string, mixed>  $articulo
 */
function servicioReglaAplicabilidad(array $articulo, IaFalsa $ia, ExistenciasFalsas $existencias): ReconciliadorService
{
    return new ReconciliadorService(
        new InventarioFalso([$articulo]),
        $ia,
        $existencias,
        new ValidadorEsquemaReconciliacion,
    );
}

it('un producto variable que coincide por SKU queda pendiente sin tocar la tienda', function () {
    $producto = productoReglaAplicabilidad('CAF-VAR', 'variable', null);
    $ia = new IaFalsa;
    $existencias = new ExistenciasFalsas;

    $resumen = servicioReglaAplicabilidad([
        'codigo' => 'CAF-VAR',
        'descripcion' => 'CAFE VARIABLE',
        'categoria' => 'CAF-MOL',
        'existencias' => 42,
        'bodega' => 'BOD-CENTRAL',
    ], $ia, $existencias)->ejecutar();

    expect($resumen['por_sku'])->toBe(1)
        ->and($resumen['aplicadas'])->toBe(0)
        ->and($resumen['pendientes'])->toBe(1)
        ->and($ia->llamadas)->toBe(0)
        ->and($existencias->llamadas)->toBe([]);

    $registro = ReconciliacionModel::query()->sole();

    expect($registro->estado)->toBe('pendiente')
        ->and($registro->id_producto)->toBe((int) $producto->id)
        ->and($registro->existencias_anteriores)->toBeNull()
        ->and($registro->justificacion)->toContain('variaciones o componentes');

    $this->assertDatabaseHas('productos', [
        'id' => $producto->id,
        'existencias' => null,
    ]);
});

it('un producto agrupado que coincide por SKU queda pendiente sin tocar la tienda', function () {
    $producto = productoReglaAplicabilidad('KIT-BAR-01', 'agrupado', null);
    $ia = new IaFalsa;
    $existencias = new ExistenciasFalsas;

    $resumen = servicioReglaAplicabilidad([
        'codigo' => 'KIT-BAR-01',
        'descripcion' => 'KIT DE BARISTA',
        'categoria' => 'ACC',
        'existencias' => 8,
        'bodega' => 'BOD-CENTRAL',
    ], $ia, $existencias)->ejecutar();

    expect($resumen['por_sku'])->toBe(1)
        ->and($resumen['aplicadas'])->toBe(0)
        ->and($resumen['pendientes'])->toBe(1)
        ->and($existencias->llamadas)->toBe([]);

    $registro = ReconciliacionModel::query()->sole();

    expect($registro->estado)->toBe('pendiente')
        ->and($registro->id_producto)->toBe((int) $producto->id)
        ->and($registro->justificacion)->toContain('variaciones o componentes');

    $this->assertDatabaseHas('productos', [
        'id' => $producto->id,
        'existencias' => null,
    ]);
});

it('un producto simple sin existencias anteriores queda pendiente sin tocar la tienda', function () {
    $producto = productoReglaAplicabilidad('CAF-NULL', 'simple', null);
    $ia = new IaFalsa;
    $existencias = new ExistenciasFalsas;

    $resumen = servicioReglaAplicabilidad([
        'codigo' => 'CAF-NULL',
        'descripcion' => 'CAFE SIN STOCK',
        'categoria' => 'CAF-GR',
        'existencias' => 12,
        'bodega' => 'BOD-CENTRAL',
    ], $ia, $existencias)->ejecutar();

    expect($resumen['aplicadas'])->toBe(0)
        ->and($resumen['pendientes'])->toBe(1)
        ->and($existencias->llamadas)->toBe([]);

    $registro = ReconciliacionModel::query()->sole();

    expect($registro->estado)->toBe('pendiente')
        ->and($registro->id_producto)->toBe((int) $producto->id)
        ->and($registro->existencias_anteriores)->toBeNull()
        ->and($registro->justificacion)->toContain('no se puede revertir');

    $this->assertDatabaseHas('productos', [
        'id' => $producto->id,
        'existencias' => null,
    ]);
});

it('una propuesta de la IA sobre un producto variable queda pendiente aunque supere el umbral', function () {
    $producto = productoReglaAplicabilidad('CAF-VAR-IA', 'variable', null);
    $existencias = new ExistenciasFalsas;

    $ia = new IaFalsa([
        'codigo_articulo' => 'OLD-VAR',
        'id_producto' => (int) $producto->id,
        'confianza' => 0.99,
        'justificacion' => 'Descripcion parecida.',
    ]);

    $resumen = servicioReglaAplicabilidad([
        'codigo' => 'OLD-VAR',
        'descripcion' => 'CAFE MOLIDO',
        'categoria' => 'CAF-MOL',
        'existencias' => 7,
        'bodega' => 'BOD-CENTRAL',
    ], $ia, $existencias)->ejecutar();

    expect($resumen['propuestas_ia'])->toBe(1)
        ->and($resumen['aplicadas'])->toBe(0)
        ->and($resumen['pendientes'])->toBe(1)
        ->and($existencias->llamadas)->toBe([]);

    $registro = ReconciliacionModel::query()->sole();

    expect($registro->estado)->toBe('pendiente')
        ->and($registro->origen)->toBe('ia')
        ->and($registro->justificacion)->toContain('requiere revision manual');
});

it('aprobar una propuesta de un producto no aplicable responde error de dominio', function () {
    $producto = productoReglaAplicabilidad('CAF-VAR-AP', 'variable', null);
    $existencias = new ExistenciasFalsas;

    $servicio = new ReconciliadorService(
        new InventarioFalso,
        new IaFalsa,
        $existencias,
        new ValidadorEsquemaReconciliacion,
    );

    $registro = ReconciliacionModel::create([
        'codigo_articulo' => 'OLD-VAR-AP',
        'descripcion' => 'CAFE VARIABLE',
        'id_producto' => (int) $producto->id,
        'confianza' => 0.99,
        'justificacion' => 'Propuesta de prueba.',
        'estado' => 'pendiente',
        'origen' => 'ia',
        'existencias_nuevas' => 5,
    ]);

    expect(fn () => $servicio->aprobar((int) $registro->id))
        ->toThrow(DomainException::class, 'requiere revision manual');

    expect($existencias->llamadas)->toBe([]);

    $this->assertDatabaseHas('reconciliaciones', [
        'id' => $registro->id,
        'estado' => 'pendiente',
    ]);

    $this->assertDatabaseHas('productos', [
        'id' => $producto->id,
        'existencias' => null,
    ]);
});

it('revertir una propuesta aprobada sin existencias anteriores responde error de dominio', function () {
    $producto = productoReglaAplicabilidad('CAF-REV-NULL', 'simple', 5);
    $existencias = new ExistenciasFalsas;

    $servicio = new ReconciliadorService(
        new InventarioFalso,
        new IaFalsa,
        $existencias,
        new ValidadorEsquemaReconciliacion,
    );

    $registro = ReconciliacionModel::create([
        'codigo_articulo' => 'OLD-REV-NULL',
        'descripcion' => 'REGISTRO VIEJO',
        'id_producto' => (int) $producto->id,
        'confianza' => 0.99,
        'justificacion' => 'Registro previo sin stock anterior.',
        'estado' => 'aprobada',
        'origen' => 'ia',
        'existencias_anteriores' => null,
        'existencias_nuevas' => 9,
    ]);

    expect(fn () => $servicio->revertir((int) $registro->id))
        ->toThrow(DomainException::class, 'La propuesta no guarda las existencias anteriores.');

    expect($existencias->llamadas)->toBe([]);

    $this->assertDatabaseHas('productos', [
        'id' => $producto->id,
        'existencias' => 5,
    ]);
});
