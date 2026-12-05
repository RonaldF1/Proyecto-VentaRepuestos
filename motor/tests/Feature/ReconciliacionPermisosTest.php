<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('operador recibe 403 al ejecutar reconciliacion', function () {
    $operador = User::create([
        'name' => 'Operador',
        'email' => 'operador403@example.test',
        'password' => 'ClaveFicticiaSoloTest123!',
        'role' => 'operador',
    ]);

    Sanctum::actingAs($operador);

    $this->postJson('/api/v1/reconciliaciones/ejecutar')
        ->assertStatus(403);
});

it('usuario sin token recibe 401', function () {
    $this->postJson('/api/v1/reconciliaciones/ejecutar')
        ->assertStatus(401);
});
