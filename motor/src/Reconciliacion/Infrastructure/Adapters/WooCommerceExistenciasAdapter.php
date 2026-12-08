<?php

declare(strict_types=1);

namespace Src\Reconciliacion\Infrastructure\Adapters;

use Illuminate\Support\Facades\Http;
use Src\Integracion\Bitacora\Infrastructure\Persistence\Models\BitacoraModel;
use Src\Reconciliacion\Domain\Contracts\ActualizadorExistenciasPort;
use Throwable;

/**
 * Actualiza existencias por la API REST de WooCommerce.
 *
 * El id que recibe es el de la tienda (`productos.id_tienda`), no el id interno
 * del motor.
 *
 * Si la tienda responde 429 se espera lo indicado en Retry-After y se reintenta
 * una sola vez (apartado 4.3.6). Cada llamada queda en la bitacora.
 */
final class WooCommerceExistenciasAdapter implements ActualizadorExistenciasPort
{
    private const MAX_INTENTOS = 2;

    private readonly EsperaRetryAfter $espera;

    public function __construct(?callable $dormir = null)
    {
        $this->espera = new EsperaRetryAfter($dormir);
    }

    public function actualizarExistencias(int $idTienda, int $existencias): void
    {
        $url = rtrim((string) config('services.woocommerce.url', ''), '/');
        $clave = (string) config('services.woocommerce.key', '');
        $secreto = (string) config('services.woocommerce.secret', '');

        if ($url === '' || $clave === '' || $secreto === '') {
            throw new \RuntimeException('WooCommerce no esta configurado (WOOCOMMERCE_URL/KEY/SECRET).');
        }

        if (! str_starts_with(strtolower($url), 'https://')) {
            throw new \RuntimeException('WOOCOMMERCE_URL debe usar HTTPS para no exponer credenciales.');
        }

        $inicio = microtime(true);
        $intentos = 0;
        $codigoHttp = null;

        try {
            while ($intentos < self::MAX_INTENTOS) {
                $intentos++;

                $respuesta = Http::withBasicAuth($clave, $secreto)
                    ->acceptJson()
                    ->asJson()
                    ->timeout(15)
                    ->put($url.'/wp-json/wc/v3/products/'.$idTienda, [
                        'stock_quantity' => $existencias,
                        'manage_stock' => true,
                    ]);

                $codigoHttp = $respuesta->status();

                if ($codigoHttp === 429) {
                    if ($intentos >= self::MAX_INTENTOS) {
                        break;
                    }

                    $this->espera->esperarSegunRespuesta($respuesta);

                    continue;
                }

                $respuesta->throw();

                $this->registrar($idTienda, 'exito', $codigoHttp, $inicio, $intentos);

                return;
            }

            throw new \RuntimeException(
                'WooCommerce mantiene el limite de tasa (429) despues de esperar Retry-After.'
            );
        } catch (Throwable $e) {
            $this->registrar($idTienda, 'fallo', $codigoHttp, $inicio, max(1, $intentos), $e->getMessage());

            throw $e;
        }
    }

    private function registrar(
        int $idTienda,
        string $estado,
        ?int $codigoHttp,
        float $inicio,
        int $intentos,
        ?string $error = null,
    ): void {
        try {
            BitacoraModel::create([
                'fecha' => now(),
                'direccion' => 'saliente',
                'sistema' => 'tienda',
                'operacion' => 'actualizar_existencias',
                'estado' => $estado,
                'codigo_http' => $codigoHttp,
                'intentos' => max(1, $intentos),
                'duracion_ms' => (int) round((microtime(true) - $inicio) * 1000),
                'correlacion' => 'reconciliacion:tienda:'.$idTienda,
                'error' => $error,
            ]);
        } catch (Throwable) {
            // La bitacora nunca debe tumbar la operacion principal.
        }
    }
}
