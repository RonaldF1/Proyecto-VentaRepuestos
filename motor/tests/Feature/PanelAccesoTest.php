<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('redirige al login cuando no hay sesion', function () {
    $this->get('/panel')
        ->assertRedirect('/panel/login');
});

it('permite al administrador ver las tres tablas', function () {
    $administrador = User::create([
        'name' => 'Administrador',
        'email' => 'admin-panel@example.test',
        'password' => 'ClaveFicticiaSoloTest123!',
        'role' => 'administrador',
    ]);

    $this->actingAs($administrador)
        ->get('/panel')
        ->assertOk()
        ->assertSee('Resumen de las últimas 24 horas')
        ->assertSee('Últimos 50 fallos')
        ->assertSee('Reconciliaciones pendientes');
});

it('permite al operador entrar al panel', function () {
    $operador = User::create([
        'name' => 'Operador',
        'email' => 'operador-panel@example.test',
        'password' => 'ClaveFicticiaSoloTest123!',
        'role' => 'operador',
    ]);

    $this->actingAs($operador)
        ->get('/panel')
        ->assertOk()
        ->assertSee('Panel de observabilidad');
});

it('rechaza usuarios con roles no autorizados', function () {
    $usuario = User::create([
        'name' => 'Invitado',
        'email' => 'invitado-panel@example.test',
        'password' => 'ClaveFicticiaSoloTest123!',
        'role' => 'invitado',
    ]);

    $this->actingAs($usuario)
        ->get('/panel')
        ->assertForbidden();
});
