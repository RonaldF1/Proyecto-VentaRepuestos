<?php

// C4 · feature · Project 1, 6.8.2 · direccion-normalizada.schema.json "required"
// Expected: a model output without a required field ("distrito") is not saved;
// the address stays pending review.

use App\Conectores\ConectorInterface;
use App\Jobs\ProcesarPedidoWebhookJob;
use App\Models\Pedido;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

it('C4 does not save a model output that lacks the required field distrito', function () {
    Http::preventStrayRequests();
    Config::set('services.gemini.key', 'test-key');

    // Valid in everything except the missing "distrito". "Alajuela" avoids accented provinces.
    $modelOutput = [
        'provincia' => 'Alajuela',
        'canton' => 'San Carlos',
        'otras_senas' => '200 metros este del parque',
        'confianza' => 0.95,
    ];

    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode($modelOutput)]]]]],
        ], 200),
    ]);

    app()->bind(ConectorInterface::class, fn () => new class implements ConectorInterface {
        public function ejecutar(Pedido $pedido): array
        {
            return ['estado' => 'exito', 'detalle' => 'fake', 'referencia_externa' => null];
        }
    });

    Pedido::create([
        'id' => 4001,
        'estado' => 'processing',
        'total' => 1000,
        'creado_en' => now(),
        'lineas' => [],
        'direccion_texto' => 'Alajuela, San Carlos, 200 metros este del parque',
    ]);

    app()->call([new ProcesarPedidoWebhookJob(4001), 'handle']);

    $pedido = Pedido::find(4001);
    expect($pedido->direccion_estado)->toBe('pendiente_revision')
        ->and($pedido->direccion_normalizada)->toBeNull();
})->group('feature');
