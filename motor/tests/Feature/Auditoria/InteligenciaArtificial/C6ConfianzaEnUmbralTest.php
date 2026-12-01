<?php

// C6 · Confianza exactamente 0.85 (el umbral es inclusivo).
// Referencia: Proyecto 1, 6.8.2 y 6.8.3 · Aclaración 3.4 (umbral exacto).

use App\Jobs\ProcesarPedidoWebhookJob;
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

it('C6: acepta y guarda la direccion cuando la confianza es exactamente 0.85', function () {
    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode([
                'provincia' => 'Alajuela',
                'canton' => 'San Carlos',
                'distrito' => 'Quesada',
                'otras_senas' => '200 metros este del parque',
                'confianza' => 0.85,
            ])]]]]],
        ], 200),
        // El conector logístico no forma parte de este caso; se simula para que no salga a internet.
        '*' => Http::response(['error' => 'conector simulado'], 500),
    ]);

    $pedido = Pedido::create([
        'id' => 9506,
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

    $pedido->refresh();

    expect($pedido->direccion_estado)->toBe('normalizada')
        ->and($pedido->direccion_normalizada)->toMatchArray([
            'provincia' => 'Alajuela',
            'canton' => 'San Carlos',
            'distrito' => 'Quesada',
            'confianza' => 0.85,
        ]);
})->group('boundary');
