<?php

// C12 · Una falla del proveedor de IA queda en la bitácora como fallo.
// Referencia: Proyecto 1, 6.7.1 y 6.8.3.
// Tipo: feature. El modelo simulado responde HTTP 500.

use App\Jobs\ProcesarPedidoWebhookJob;
use App\Models\Bitacora;
use App\Models\Pedido;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Config::set('services.gemini.key', 'gemini-key-falsa-auditoria');
    Config::set('services.shippo.key', 'shippo-key-falsa-auditoria');
});

it('C12: registra en la bitacora un fallo de la IA cuando el proveedor responde HTTP 500', function () {
    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response(['error' => 'error interno simulado'], 500),
        '*' => Http::response(['error' => 'no se esperaba esta llamada'], 500),
    ]);

    $pedido = Pedido::create([
        'id' => 9512,
        'estado' => 'processing',
        'moneda' => 'CRC',
        'total' => 10000,
        'creado_en' => now(),
        'lineas' => [],
        'direccion_texto' => 'Alajuela, San Carlos, Quesada, 200 metros este del parque',
    ]);

    (new ProcesarPedidoWebhookJob($pedido->id))->handle(
        app(\App\Services\NormalizadorDireccionService::class),
        app(\App\Conectores\ConectorInterface::class),
    );

    $registrosIa = Bitacora::where('sistema', 'ia')
        ->where('correlacion', 'pedido-' . $pedido->id)
        ->pluck('estado')
        ->all();

    expect($registrosIa)->toContain('fallo');
})->group('feature');
