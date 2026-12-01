<?php

// C10 · stress · Project 1, 6.8.3 ("the engine keeps working")
// Expected: 100 orders in a row with the AI provider failing every third call:
// no order is lost, the failed ones are pending review, the rest are normalized.

use App\Conectores\ConectorInterface;
use App\Jobs\ProcesarPedidoWebhookJob;
use App\Models\Pedido;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

it('C10 keeps every order and marks failed normalizations as pending under volume', function () {
    Http::preventStrayRequests();
    Config::set('services.gemini.key', 'test-key');

    $calls = 0;
    $validOutput = [
        'provincia' => 'Alajuela',
        'canton' => 'San Carlos',
        'distrito' => 'Quesada',
        'otras_senas' => '200 metros este del parque',
        'confianza' => 0.95,
    ];

    Http::fake([
        'generativelanguage.googleapis.com/*' => function () use (&$calls, $validOutput) {
            $calls++;
            if ($calls % 3 === 0) {
                return Http::response(['error' => 'Simulated internal error'], 500);
            }

            return Http::response([
                'candidates' => [['content' => ['parts' => [['text' => json_encode($validOutput)]]]]],
            ], 200);
        },
    ]);

    app()->bind(ConectorInterface::class, fn () => new class implements ConectorInterface {
        public function ejecutar(Pedido $pedido): array
        {
            return ['estado' => 'exito', 'detalle' => 'fake', 'referencia_externa' => null];
        }
    });

    foreach (range(1, 100) as $i) {
        Pedido::create([
            'id' => 10000 + $i,
            'estado' => 'processing',
            'total' => 1000,
            'creado_en' => now(),
            'lineas' => [],
            'direccion_texto' => "Alajuela, San Carlos, casa {$i}",
        ]);
        app()->call([new ProcesarPedidoWebhookJob(10000 + $i), 'handle']);
    }

    expect(Pedido::count())->toBe(100)
        ->and(Pedido::where('direccion_estado', 'pendiente_revision')->count())->toBe(33)
        ->and(Pedido::where('direccion_estado', 'normalizada')->count())->toBe(67);
})->group('stress');
