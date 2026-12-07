<?php

declare(strict_types=1);

// Prueba 4.6.1.a — Un SOAP Fault del sistema heredado no interrumpe la
// reconciliacion y queda en la bitacora.

use Illuminate\Foundation\Testing\RefreshDatabase;
use Src\Integracion\Bitacora\Infrastructure\Persistence\Models\BitacoraModel;
use Src\Reconciliacion\Application\ReconciliadorService;
use Src\Reconciliacion\Domain\Servicios\ValidadorEsquemaReconciliacion;
use Tests\Support\Reconciliacion\ExistenciasFalsas;
use Tests\Support\Reconciliacion\IaFalsa;
use Tests\Support\Reconciliacion\InventarioFalso;

uses(RefreshDatabase::class);

it('un SOAP Fault del sistema heredado no interrumpe la reconciliacion y queda en la bitacora', function () {
    $ia = new IaFalsa();
    $existencias = new ExistenciasFalsas();

    $servicio = new ReconciliadorService(
        new InventarioFalso(error: new RuntimeException('SOAP Fault: servicio heredado no disponible')),
        $ia,
        $existencias,
        new ValidadorEsquemaReconciliacion(),
    );

    $resumen = $servicio->ejecutar();

    expect($resumen['ejecutada'])->toBeFalse()
        ->and($resumen['errores'])->toBe(1)
        ->and($resumen['articulos'])->toBe(0)
        ->and($ia->llamadas)->toBe(0)
        ->and($existencias->llamadas)->toBe([]);

    $this->assertDatabaseHas('bitacoras', [
        'sistema' => 'heredado',
        'operacion' => 'reconciliar_inventario',
        'estado' => 'fallo',
    ]);

    $bitacora = BitacoraModel::query()
        ->where('sistema', 'heredado')
        ->where('estado', 'fallo')
        ->latest('id')
        ->first();

    expect($bitacora)->not->toBeNull()
        ->and($bitacora->error)->toContain('SOAP Fault');
});
