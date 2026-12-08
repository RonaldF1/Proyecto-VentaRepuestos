<?php

declare(strict_types=1);

namespace Src\Reconciliacion\Infrastructure\Adapters;

use Src\Integracion\Bitacora\Infrastructure\Persistence\Models\BitacoraModel;
use Src\Reconciliacion\Domain\Contracts\InventarioHeredadoPort;
use Throwable;

/**
 * Cliente SOAP del sistema heredado.
 *
 * Envuelve SoapClient para que el resto del motor dependa del puerto y para que
 * las pruebas puedan simular el servicio. Cada llamada deja un registro con
 * sistema "heredado" en la bitacora.
 */
final class SoapInventarioAdapter implements InventarioHeredadoPort
{
    public function __construct(
        private readonly string $url,
        private readonly int $timeout = 10,
    ) {
    }

    public function listarInventario(): array
    {
        $inicio = microtime(true);
        $cliente = null;

        try {
            $cliente = new \SoapClient($this->urlWsdl(), [
                'connection_timeout' => $this->timeout,
                'timeout' => $this->timeout,
                'cache_wsdl' => WSDL_CACHE_NONE,
                'exceptions' => true,
                'encoding' => 'UTF-8',
                'trace' => true,
            ]);

            $respuesta = $cliente->ListarInventario();
            $articulos = $this->normalizar($respuesta);

            $this->registrar('exito', $this->codigoHttp($cliente), $inicio, count($articulos));

            return $articulos;
        } catch (\SoapFault $e) {
            $this->registrar('fallo', $this->codigoHttp($cliente), $inicio, 0, 'SOAP Fault: '.$e->getMessage());

            throw new \RuntimeException('El sistema heredado respondio un SOAP Fault: '.$e->getMessage(), 0, $e);
        } catch (Throwable $e) {
            $this->registrar('fallo', $this->codigoHttp($cliente), $inicio, 0, $e->getMessage());

            throw new \RuntimeException('No se pudo consultar el sistema heredado: '.$e->getMessage(), 0, $e);
        }
    }

    /**
     * Codigo HTTP real de la ultima respuesta SOAP, si el transporte lo expone.
     */
    private function codigoHttp(?\SoapClient $cliente): ?int
    {
        if ($cliente === null) {
            return null;
        }

        $cabeceras = $cliente->__getLastResponseHeaders();

        if (! is_string($cabeceras) || preg_match('/^HTTP\/\S+\s+(\d{3})/', $cabeceras, $coincidencia) !== 1) {
            return null;
        }

        return (int) $coincidencia[1];
    }

    private function urlWsdl(): string
    {
        $url = rtrim($this->url, '/');

        if (str_contains($url, '?wsdl')) {
            return $url;
        }

        return str_contains($url, '?') ? $url.'&wsdl' : $url.'?wsdl';
    }

    /**
     * @return list<array{codigo: string, descripcion: string, categoria: string, existencias: int, bodega: string}>
     */
    private function normalizar(mixed $respuesta): array
    {
        $datos = is_object($respuesta) ? get_object_vars($respuesta) : (array) $respuesta;

        if (! array_key_exists('articulo', $datos)) {
            foreach ($datos as $valor) {
                if (is_array($valor) && array_key_exists('articulo', $valor)) {
                    $datos = $valor;

                    break;
                }
            }
        }

        $items = $datos['articulo'] ?? [];

        if (is_object($items)) {
            $items = [$items];
        }

        if (! is_array($items)) {
            return [];
        }

        $articulos = [];

        foreach ($items as $item) {
            $articulo = is_object($item) ? get_object_vars($item) : (array) $item;

            if (! isset($articulo['codigo']) || $articulo['codigo'] === '') {
                continue;
            }

            $existencias = $articulo['existencias'] ?? null;
            if (is_string($existencias) && preg_match('/^-?\d+$/', $existencias) === 1) {
                $existencias = (int) $existencias;
            }

            if (! is_int($existencias) || $existencias < 0) {
                throw new \RuntimeException('El inventario heredado devolvio existencias invalidas para '.$articulo['codigo'].'.');
            }

            $articulos[] = [
                'codigo' => (string) $articulo['codigo'],
                'descripcion' => (string) ($articulo['descripcion'] ?? ''),
                'categoria' => (string) ($articulo['categoria'] ?? ''),
                'existencias' => $existencias,
                'bodega' => (string) ($articulo['bodega'] ?? ''),
            ];
        }

        return $articulos;
    }

    private function registrar(
        string $estado,
        ?int $codigoHttp,
        float $inicio,
        int $cantidad,
        ?string $error = null,
    ): void {
        try {
            BitacoraModel::create([
                'fecha' => now(),
                'direccion' => 'saliente',
                'sistema' => 'heredado',
                'operacion' => 'ListarInventario',
                'estado' => $estado,
                'codigo_http' => $codigoHttp,
                'intentos' => 1,
                'duracion_ms' => (int) round((microtime(true) - $inicio) * 1000),
                'correlacion' => 'heredado:ListarInventario',
                'error' => $error ?? ($estado === 'exito' ? null : 'Sin detalle'),
            ]);
        } catch (Throwable) {
            // La bitacora nunca debe tumbar la operacion principal.
        }
    }
}
