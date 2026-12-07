<?php

declare(strict_types=1);

// Apartado 4.3.6 — Cuando la tienda o el modelo responden 429, el motor espera
// lo indicado en Retry-After antes de reintentar y no entra en bucle.

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Src\Reconciliacion\Infrastructure\Adapters\EsperaRetryAfter;
use Src\Reconciliacion\Infrastructure\Adapters\GeminiReconciliadorAdapter;
use Src\Reconciliacion\Infrastructure\Adapters\WooCommerceExistenciasAdapter;

uses(RefreshDatabase::class);

it('espera Retry-After y reintenta una vez cuando el modelo responde 429', function () {
    Http::preventStrayRequests();
    Config::set('services.gemini.key', 'clave-de-prueba');

    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::sequence()
            ->push(['error' => 'rate limit'], 429, ['Retry-After' => '7'])
            ->push([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'codigo_articulo' => 'OLD-1',
                                'id_producto' => 10,
                                'confianza' => 0.9,
                                'justificacion' => 'Coincidencia.',
                            ]),
                        ]],
                    ],
                ]],
            ], 200),
    ]);

    $esperas = [];
    $adapter = new GeminiReconciliadorAdapter(function (int $segundos) use (&$esperas): void {
        $esperas[] = $segundos;
    });

    $salida = $adapter->proponer(
        ['codigo' => 'OLD-1', 'descripcion' => 'CAFE', 'categoria' => 'CAF-GR', 'existencias' => 5, 'bodega' => 'B1'],
        [['id' => 10, 'sku' => 'CAF-1', 'nombre' => 'Cafe', 'categorias' => []]],
    );

    expect($esperas)->toBe([7])
        ->and($salida['id_producto'])->toBe(10);

    Http::assertSentCount(2);

    $this->assertDatabaseHas('bitacoras', [
        'sistema' => 'ia',
        'operacion' => 'reconciliar_inventario',
        'estado' => 'exito',
        'codigo_http' => 200,
        'intentos' => 2,
    ]);
});

it('no reintenta en bucle si el modelo mantiene el 429', function () {
    Http::preventStrayRequests();
    Config::set('services.gemini.key', 'clave-de-prueba');

    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::sequence()
            ->push(['error' => 'rate limit'], 429, ['Retry-After' => '3'])
            ->push(['error' => 'rate limit'], 429, ['Retry-After' => '3']),
    ]);

    $esperas = [];
    $adapter = new GeminiReconciliadorAdapter(function (int $segundos) use (&$esperas): void {
        $esperas[] = $segundos;
    });

    expect(fn () => $adapter->proponer(['codigo' => 'OLD-1'], []))
        ->toThrow(RuntimeException::class, 'mantiene el limite de tasa');

    expect($esperas)->toBe([3]);
    Http::assertSentCount(2);

    $this->assertDatabaseHas('bitacoras', [
        'sistema' => 'ia',
        'estado' => 'fallo',
        'codigo_http' => 429,
        'intentos' => 2,
    ]);
});

it('espera Retry-After y reintenta una vez cuando la tienda responde 429', function () {
    Http::preventStrayRequests();
    Config::set('services.woocommerce.url', 'https://tienda.test');
    Config::set('services.woocommerce.key', 'ck_test');
    Config::set('services.woocommerce.secret', 'cs_test');

    Http::fake([
        'tienda.test/wp-json/wc/v3/products/55' => Http::sequence()
            ->push(['error' => 'rate limit'], 429, ['Retry-After' => '5'])
            ->push(['id' => 55, 'stock_quantity' => 12], 200),
    ]);

    $esperas = [];
    $adapter = new WooCommerceExistenciasAdapter(function (int $segundos) use (&$esperas): void {
        $esperas[] = $segundos;
    });

    $adapter->actualizarExistencias(55, 12);

    expect($esperas)->toBe([5]);
    Http::assertSentCount(2);

    $this->assertDatabaseHas('bitacoras', [
        'sistema' => 'tienda',
        'operacion' => 'actualizar_existencias',
        'estado' => 'exito',
        'codigo_http' => 200,
        'intentos' => 2,
    ]);
});

it('interpreta Retry-After como segundos o como fecha HTTP', function () {
    $espera = new EsperaRetryAfter();

    expect($espera->segundos('30'))->toBe(30)
        ->and($espera->segundos(''))->toBe(1)
        ->and($espera->segundos('texto-invalido'))->toBe(1)
        ->and($espera->segundos('30', 1, 10))->toBe(10)
        ->and($espera->segundos(gmdate('D, d M Y H:i:s', time() + 20).' GMT'))->toBeGreaterThanOrEqual(18);
});
