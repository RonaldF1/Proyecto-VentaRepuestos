<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class TokenController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $datos = [
            'email' => $request->input('email')
                ?? $request->input('correo'),
            'password' => $request->input('password')
                ?? $request->input('contrasena'),
        ];

        $validador = Validator::make($datos, [
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if ($validador->fails()) {
            $detalles = [];

            foreach ($validador->errors()->messages() as $campo => $mensajes) {
                foreach ($mensajes as $mensaje) {
                    $detalles[] = [
                        'campo' => $campo,
                        'mensaje' => $mensaje,
                    ];
                }
            }

            return response()->json([
                'error' => [
                    'codigo' => 'validacion',
                    'mensaje' => 'Los datos enviados no son validos.',
                    'detalles' => $detalles,
                ],
            ], 422);
        }

        $usuario = User::where('email', $datos['email'])->first();

        if (
            ! $usuario ||
            ! Hash::check($datos['password'], $usuario->password)
        ) {
            return response()->json([
                'error' => [
                    'codigo' => 'no_autenticado',
                    'mensaje' => 'Credenciales incorrectas.',
                    'detalles' => [],
                ],
            ], 401);
        }

        $token = $usuario->createToken('motor-api')->plainTextToken;

        return response()->json([
            'token' => $token,
            'tipo' => 'Bearer',
            'usuario' => [
                'id' => $usuario->id,
                'nombre' => $usuario->name,
                'correo' => $usuario->email,
                'rol' => $usuario->role,
            ],
        ], 200);
    }
}
