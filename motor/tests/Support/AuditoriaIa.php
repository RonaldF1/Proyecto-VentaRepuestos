<?php

namespace Tests\Support;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Shared support for the AI-track audit tests (Applied Research 2).
 *
 * Every audit test uses the same fake model response and the same offline setup,
 * so the results do not depend on the internet or on a PostgreSQL server.
 */
class AuditoriaIa
{
    public const URL_MODELO = '*generativelanguage.googleapis.com*';

    /** A valid DireccionNormalizada output with high confidence. */
    public static function direccionValida(array $cambios = []): array
    {
        return array_merge([
            'provincia' => 'Alajuela',
            'canton' => 'San Carlos',
            'distrito' => 'Ciudad Quesada',
            'otras_senas' => '200 metros este del parque',
            'confianza' => 0.95,
        ], $cambios);
    }

    /** Wraps a model output in the Gemini response envelope. */
    public static function respuestaGemini(array|string $salida)
    {
        $texto = is_array($salida) ? json_encode($salida) : $salida;

        return Http::response([
            'candidates' => [['content' => ['parts' => [['text' => $texto]]]]],
        ], 200);
    }

    /** Creates an order waiting for address normalization and runs the processing job. */
    public static function procesarPedido(int $id, string $direccionTexto = 'Alajuela, San Carlos, 200 metros este del parque'): \App\Models\Pedido
    {
        \App\Models\Pedido::create([
            'id' => $id,
            'estado' => 'processing',
            'moneda' => 'CRC',
            'total' => 24500,
            'creado_en' => now(),
            'lineas' => [['nombre' => 'Pastillas de freno', 'cantidad' => 1]],
            'direccion_estado' => 'sin_procesar',
            'direccion_texto' => $direccionTexto,
            'direccion_normalizada' => null,
            'conector_estado' => 'pendiente',
        ]);

        dispatch_sync(new \App\Jobs\ProcesarPedidoWebhookJob($id));

        return \App\Models\Pedido::findOrFail($id);
    }

    /**
     * Offline setup: no real request is allowed, a fake key makes the engine call
     * the (faked) model, and an in-memory SQLite database replaces PostgreSQL.
     */
    public static function prepararEntorno(): void
    {
        Http::preventStrayRequests();

        Config::set('services.gemini.key', 'clave-falsa-de-auditoria');
        Config::set('services.openai.key', null);
        putenv('GEMINI_API_KEY=clave-falsa-de-auditoria');
        putenv('OPENAI_API_KEY=');
        $_ENV['GEMINI_API_KEY'] = 'clave-falsa-de-auditoria';
        $_ENV['OPENAI_API_KEY'] = '';
        $_SERVER['GEMINI_API_KEY'] = 'clave-falsa-de-auditoria';
        $_SERVER['OPENAI_API_KEY'] = '';

        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        Artisan::call('migrate', ['--database' => 'sqlite', '--force' => true]);
    }
}
