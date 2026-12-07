<?php

// C9 · Salidas del modelo que no se pueden interpretar como un objeto JSON.
// Referencia: Proyecto 1, 6.8.2 y 6.8.3 · Aclaraciones 3.3 y 3.4 · OWASP API10:2023.
// Misma causa que C7 y C10 (H1): el respaldo local inventa una dirección normalizada.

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

it('C9: deja la direccion pendiente de revision y no la guarda cuando la salida del modelo es malformada', function (string $salidaModelo) {
    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => $salidaModelo]]]]],
        ], 200),
        '*' => Http::response(['error' => 'conector simulado'], 500),
    ]);

    $pedido = Pedido::create([
        'id' => 9509,
        'estado' => 'processing',
        'moneda' => 'CRC',
        'total' => 10000,
        'creado_en' => now(),
        'lineas' => [],
        'direccion_texto' => 'Heredia, Barva, San Pablo, frente a la escuela',
    ]);

    (new ProcesarPedidoWebhookJob($pedido->id))->handle(
        app(\App\Services\NormalizadorDireccionService::class),
        app(\App\Conectores\ConectorInterface::class),
    );

    $pedido->refresh();

    expect($pedido->direccion_estado)->toBe('pendiente_revision')
        ->and($pedido->direccion_normalizada)->toBeNull();
})->with([
    'texto que no es JSON' => ['La dirección es Heredia, Barva, San Pablo.'],
    'contenido vacío' => [''],
    'JSON truncado' => ['{"provincia": "Heredia", "canton": "Barva", "distr'],
    'arreglo JSON' => ['["Heredia", "Barva", "San Pablo"]'],
])->group('dataset');
