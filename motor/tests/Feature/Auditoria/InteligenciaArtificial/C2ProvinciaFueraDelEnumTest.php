<?php

// C2 · Provincia fuera del enum del esquema.
// Referencia: Proyecto 1, 6.8.2 · direccion-normalizada.schema.json (provincia.enum).
// Tipo: feature. El validador del motor (validarContraEsquema) es privado, así que
// se prueba a través del job que normaliza la dirección.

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

it('C2: deja la direccion pendiente de revision y no la guarda cuando la provincia esta fuera del enum', function () {
    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode([
                'provincia' => 'Panamá',
                'canton' => 'San Carlos',
                'distrito' => 'Quesada',
                'otras_senas' => '200 metros este del parque',
                'confianza' => 0.95,
            ])]]]]],
        ], 200),
        '*' => Http::response(['error' => 'no se esperaba esta llamada'], 500),
    ]);

    $pedido = Pedido::create([
        'id' => 9502,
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

    expect($pedido->direccion_estado)->toBe('pendiente_revision')
        ->and($pedido->direccion_normalizada)->toBeNull();
})->group('feature');
