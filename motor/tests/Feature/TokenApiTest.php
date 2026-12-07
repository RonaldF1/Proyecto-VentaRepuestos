<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('entrega un token al administrador con credenciales correctas', function () {

    $usuario = User::create([
        'name' => 'Administrador de prueba',
        'email' => 'admin-prueba@example.test',
        'password' => 'ClaveFicticiaSoloTest123!',
        'role' => 'administrador',
    ]);

    $respuesta = $this->postJson('/api/v1/tokens', [
        'email' => 'admin-prueba@example.test',
        'password' => 'ClaveFicticiaSoloTest123!',
    ]);

    $respuesta->assertOk()
        ->assertJsonPath('tipo', 'Bearer')
        ->assertJsonPath('usuario.rol', 'administrador')
        ->assertJsonStructure(['token']);

    expect($usuario->tokens()->count())->toBe(1);
});

it('rechaza una contraseña incorrecta con HTTP 401', function () {

    User::create([
        'name' => 'Operador de prueba',
        'email' => 'operador-prueba@example.test',
        'password' => 'ClaveFicticiaSoloTest123!',
        'role' => 'operador',
    ]);

    $this->postJson('/api/v1/tokens', [
        'email' => 'operador-prueba@example.test',
        'password' => 'ContrasenaIncorrecta123!',
    ])
        ->assertStatus(401)
        ->assertJsonPath('error.codigo', 'no_autenticado');
});


it('responde 429 al superar cinco intentos por minuto', function () {

    // Usar una IP de prueba para aislar este escenario.
    $this->withServerVariables([
        'REMOTE_ADDR' => '192.0.2.77',
    ]);

    $credenciales = [
        'email' => 'inexistente@example.test',
        'password' => 'ClaveFicticiaSoloTest123!',
    ];

    // Las primeras cinco solicitudes estan permitidas.
    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/v1/tokens', $credenciales)
            ->assertStatus(401);
    }

    // La sexta solicitud debe bloquearse.
    $this->postJson('/api/v1/tokens', $credenciales)
        ->assertStatus(429)
        ->assertJsonPath('error.codigo', 'limite_excedido')
        ->assertHeader('Retry-After');
});
