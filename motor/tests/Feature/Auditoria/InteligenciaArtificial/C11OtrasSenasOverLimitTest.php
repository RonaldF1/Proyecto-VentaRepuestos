<?php

use Illuminate\Support\Facades\Http;
use Tests\Support\AuditoriaIa;

/*
 * C11 · `otras_senas` over the limit (boundary).
 * Reference: Project 1, 6.8.2 · schema `otras_senas.maxLength` = 250.
 */

beforeEach(fn () => AuditoriaIa::prepararEntorno());

it('C11. does not save an otras_senas of 251 characters and leaves the address pending review', function () {
    Http::fake([
        AuditoriaIa::URL_MODELO => AuditoriaIa::respuestaGemini(
            AuditoriaIa::direccionValida(['otras_senas' => str_repeat('a', 251)])
        ),
        '*' => Http::response([], 200),
    ]);

    $pedido = AuditoriaIa::procesarPedido(8811);

    expect($pedido->direccion_estado)->toBe('pendiente_revision')
        ->and($pedido->direccion_normalizada)->toBeNull();
})->group('boundary');
