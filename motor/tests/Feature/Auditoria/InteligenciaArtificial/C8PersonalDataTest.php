<?php

use App\Jobs\ProcesarPedidoWebhookJob;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\Support\AuditoriaIa;

/*
 * C8 · Personal data sent to the model.
 * Reference: Project 1, 6.8.1 (only the shipping address goes to the model).
 */

beforeEach(function () {
    AuditoriaIa::prepararEntorno();
    Config::set('services.webhook.secret', 'secreto-de-auditoria');
});

it('C8. sends only the shipping address text to the model', function () {
    Http::fake([
        AuditoriaIa::URL_MODELO => AuditoriaIa::respuestaGemini(AuditoriaIa::direccionValida()),
        '*' => Http::response([], 200),
    ]);

    $payload = [
        'id' => 8801,
        'status' => 'processing',
        'total' => '24500',
        'currency' => 'CRC',
        'line_items' => [['id' => 1, 'name' => 'Pastillas de freno', 'sku' => 'FRN-01', 'quantity' => 1, 'price' => '24500', 'total' => '24500']],
        'billing' => [
            'first_name' => 'Maria',
            'last_name' => 'Rojas Vargas',
            'email' => 'maria.rojas@example.com',
            'phone' => '88887777',
            'company' => '3101123456',
            'state' => 'Alajuela',
            'city' => 'San Carlos',
            'address_1' => '200 metros este del parque',
        ],
        'shipping' => [
            'first_name' => 'Maria',
            'last_name' => 'Rojas Vargas',
            'phone' => '88887777',
            'state' => 'Alajuela',
            'city' => 'San Carlos',
            'address_1' => '200 metros este del parque',
        ],
    ];

    $raw = json_encode($payload);
    $firma = base64_encode(hash_hmac('sha256', $raw, 'secreto-de-auditoria', true));

    $this->call('POST', '/api/v1/webhooks/woocommerce', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_WC_WEBHOOK_SIGNATURE' => $firma,
        'HTTP_X_WC_WEBHOOK_DELIVERY_ID' => 'auditoria-c8-001',
    ], $raw)->assertStatus(202);

    // The job runs synchronously in tests; run it explicitly if it was not dispatched.
    if (Http::recorded(fn (Request $r) => str_contains($r->url(), 'generativelanguage'))->isEmpty()) {
        dispatch_sync(new ProcesarPedidoWebhookJob(8801));
    }

    Http::assertSent(function (Request $request) {
        if (! str_contains($request->url(), 'generativelanguage')) {
            return false;
        }

        $body = $request->body();

        return str_contains($body, '200 metros este del parque')
            && ! str_contains($body, 'Maria')
            && ! str_contains($body, 'Rojas')
            && ! str_contains($body, 'maria.rojas@example.com')
            && ! str_contains($body, '88887777')
            && ! str_contains($body, '3101123456');
    });
})->group('feature');
