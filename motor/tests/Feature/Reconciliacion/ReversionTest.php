<?php

declare(strict_types=1);

// Prueba adicional de 4.2.7 — Revertir restaura las existencias anteriores y
// devuelve la propuesta a pendiente.

use Illuminate\Foundation\Testing\RefreshDatabase;
use Src\Catalogo\Productos\Infrastructure\Persistence\Models\ProductoModel;
use Src\Reconciliacion\Application\ReconciliadorService;
use Src\Reconciliacion\Domain\Servicios\ValidadorEsquemaReconciliacion;
use Src\Reconciliacion\Infrastructure\Persistence\Models\ReconciliacionDecisionModel;
use Src\Reconciliacion\Infrastructure\Persistence\Models\ReconciliacionModel;
use Tests\Support\Reconciliacion\ExistenciasFalsas;
use Tests\Support\Reconciliacion\IaFalsa;
use Tests\Support\Reconciliacion\InventarioFalso;

uses(RefreshDatabase::class);

it('revertir restaura las existencias anteriores y devuelve la propuesta a pendiente', function () {
    $producto = ProductoModel::create([
        'id_tienda' => 504,
        'sku' => 'CAF-REV',
        'nombre' => 'Cafe a revertir',
        'tipo' => 'simple',
        'precio' => 5000,
        'existencias' => 10,
        'categorias' => ['Cafe'],
        'campo_propio_nombre' => 'numero_parte_oem',
        'campo_propio_valor' => null,
        'sincronizado_en' => now(),
    ]);

    $existencias = new ExistenciasFalsas();

    $servicio = new ReconciliadorService(
        new InventarioFalso([[
            'codigo' => 'CAF-REV',
            'descripcion' => 'CAFE A REVERTIR',
            'categoria' => 'CAF-GR',
            'existencias' => 25,
            'bodega' => 'BOD-CENTRAL',
        ]]),
        new IaFalsa(),
        $existencias,
        new ValidadorEsquemaReconciliacion(),
    );

    $servicio->ejecutar();
    $registro = ReconciliacionModel::query()->sole();

    expect($registro->estado)->toBe('aprobada')
        ->and($existencias->llamadas)->toBe([[504, 25]]);

    $revertida = $servicio->revertir((int) $registro->id);

    expect($revertida['estado'])->toBe('pendiente')
        ->and($revertida['existencias_anteriores'])->toBe(10)
        ->and($existencias->llamadas)->toBe([[504, 25], [504, 10]]);

    $this->assertDatabaseHas('productos', [
        'id' => $producto->id,
        'existencias' => 10,
    ]);

    $decision = ReconciliacionDecisionModel::query()
        ->where('accion', 'revertir')
        ->sole();

    expect($decision->estado_anterior)->toBe('aprobada')
        ->and($decision->estado_nuevo)->toBe('pendiente')
        ->and($decision->existencias_restauradas)->toBe(10);
});

it('revertir una propuesta que no esta aprobada responde con error de dominio', function () {
    $existencias = new ExistenciasFalsas();
    $servicio = new ReconciliadorService(
        new InventarioFalso(),
        new IaFalsa(),
        $existencias,
        new ValidadorEsquemaReconciliacion(),
    );

    $registro = ReconciliacionModel::create([
        'codigo_articulo' => 'OLD-777',
        'descripcion' => 'PENDIENTE',
        'estado' => 'pendiente',
        'origen' => 'ia',
        'existencias_nuevas' => 5,
    ]);

    expect(fn () => $servicio->revertir((int) $registro->id))
        ->toThrow(DomainException::class, 'Solo se puede revertir una propuesta aprobada.');

    expect($existencias->llamadas)->toBe([]);
});
