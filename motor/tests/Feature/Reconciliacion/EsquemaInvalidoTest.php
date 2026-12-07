<?php

declare(strict_types=1);

// Prueba 4.6.1.d — Una respuesta del modelo que no cumple el esquema se
// descarta. Cubre propiedad obligatoria ausente, confianza fuera de [0,1],
// propiedad adicional no permitida e id_producto inexistente.

use Illuminate\Foundation\Testing\RefreshDatabase;
use Src\Catalogo\Productos\Infrastructure\Persistence\Models\ProductoModel;
use Src\Reconciliacion\Application\ReconciliadorService;
use Src\Reconciliacion\Domain\Servicios\ValidadorEsquemaReconciliacion;
use Src\Reconciliacion\Infrastructure\Persistence\Models\ReconciliacionModel;
use Tests\Support\Reconciliacion\ExistenciasFalsas;
use Tests\Support\Reconciliacion\IaFalsa;
use Tests\Support\Reconciliacion\InventarioFalso;

uses(RefreshDatabase::class);

it('una respuesta del modelo que no cumple el esquema se descarta', function (string $caso) {
    $producto = ProductoModel::create([
        'id_tienda' => 503,
        'sku' => 'CAF-ESQUEMA',
        'nombre' => 'Cafe de prueba',
        'tipo' => 'simple',
        'precio' => 5000,
        'existencias' => 10,
        'categorias' => ['Cafe'],
        'campo_propio_nombre' => 'numero_parte_oem',
        'campo_propio_valor' => null,
        'sincronizado_en' => now(),
    ]);

    $valida = [
        'codigo_articulo' => 'OLD-888',
        'id_producto' => (int) $producto->id,
        'confianza' => 0.95,
        'justificacion' => 'Coincidencia clara.',
    ];

    $salida = match ($caso) {
        'falta_propiedad' => array_diff_key($valida, ['justificacion' => true]),
        'confianza_fuera_de_rango' => ['confianza' => 1.2] + $valida,
        'propiedad_adicional' => $valida + ['sugerencia' => 'no permitida'],
        'id_producto_inexistente' => ['id_producto' => 999999] + $valida,
    };

    $existencias = new ExistenciasFalsas();

    $servicio = new ReconciliadorService(
        new InventarioFalso([[
            'codigo' => 'OLD-888',
            'descripcion' => 'CAFE VIEJO',
            'categoria' => 'CAF-GR',
            'existencias' => 25,
            'bodega' => 'BOD-CENTRAL',
        ]]),
        new IaFalsa($salida),
        $existencias,
        new ValidadorEsquemaReconciliacion(),
    );

    $resumen = $servicio->ejecutar();

    expect($resumen['descartadas'])->toBe(1)
        ->and($resumen['aplicadas'])->toBe(0)
        ->and($resumen['pendientes'])->toBe(0)
        ->and(ReconciliacionModel::query()->count())->toBe(0)
        ->and($existencias->llamadas)->toBe([]);

    $this->assertDatabaseHas('bitacoras', [
        'sistema' => 'ia',
        'operacion' => 'reconciliar_inventario',
        'estado' => 'fallo',
    ]);

    $this->assertDatabaseHas('productos', [
        'id' => $producto->id,
        'existencias' => 10,
    ]);
})->with([
    'falta de propiedad obligatoria' => 'falta_propiedad',
    'confianza fuera de rango' => 'confianza_fuera_de_rango',
    'propiedad adicional' => 'propiedad_adicional',
    'id_producto inexistente' => 'id_producto_inexistente',
]);
