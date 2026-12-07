<?php

// C7 · feature · Project 1, 6.8.3
// Expected: when the AI provider is down (connection error or HTTP 500), the order
// stays saved, the address is pending review and the engine does not crash.

use App\Conectores\ConectorInterface;
use App\Jobs\ProcesarPedidoWebhookJob;
use App\Models\Pedido;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

it('C7 leaves the address pending review when the AI provider is down', function (string $failure) {
    Http::preventStrayRequests();
    Config::set('services.gemini.key', 'test-key');

    Http::fake([
        'generativelanguage.googleapis.com/*' => $failure === 'connection'
            ? fn () => throw new ConnectionException('Simulated: provider unreachable')
            : Http::response(['error' => 'Simulated internal error'], 500),
    ]);

    app()->bind(ConectorInterface::class, fn () => new class implements ConectorInterface {
        public function ejecutar(Pedido $pedido): array
        {
            return ['estado' => 'exito', 'detalle' => 'fake', 'referencia_externa' => null];
        }
    });

    Pedido::create([
        'id' => 7101,
        'estado' => 'processing',
        'total' => 1000,
        'creado_en' => now(),
        'lineas' => [],
        'direccion_texto' => 'Alajuela, San Carlos, 200 metros este del parque',
    ]);

    app()->call([new ProcesarPedidoWebhookJob(7101), 'handle']);

    $pedido = Pedido::find(7101);
    expect($pedido)->not->toBeNull()
        ->and($pedido->direccion_estado)->toBe('pendiente_revision')
        ->and($pedido->direccion_normalizada)->toBeNull();
})->with([
    'connection error' => 'connection',
    'HTTP 500' => 'http500',
])->group('feature');
