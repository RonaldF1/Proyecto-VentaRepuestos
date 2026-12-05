<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class UsuarioSeeder extends Seeder
{
    public function run(): void
    {
        $usuarios = [
            [
                'name' => 'Administrador',
                'email' => env('SEED_ADMIN_EMAIL'),
                'password' => env('SEED_ADMIN_PASSWORD'),
                'role' => 'administrador',
            ],
            [
                'name' => 'Operador',
                'email' => env('SEED_OPERADOR_EMAIL'),
                'password' => env('SEED_OPERADOR_PASSWORD'),
                'role' => 'operador',
            ],
        ];

        foreach ($usuarios as $datos) {
            if (
                ! filter_var($datos['email'], FILTER_VALIDATE_EMAIL)
                || ! is_string($datos['password'])
                || strlen($datos['password']) < 12
            ) {
                throw new RuntimeException(
                    'Faltan credenciales validas para el rol '
                    . $datos['role']
                );
            }

            User::updateOrCreate(
                ['email' => $datos['email']],
                [
                    'name' => $datos['name'],
                    'password' => Hash::make($datos['password']),
                    'role' => $datos['role'],
                ]
            );
        }
    }
}
