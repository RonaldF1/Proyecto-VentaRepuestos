<?php

declare(strict_types=1);

/**
 * Inventario del sistema heredado.
 *
 * Este servicio simula el sistema viejo del negocio: sus datos viven en un
 * archivo JSON y solo se exponen por SOAP. No conoce el motor ni la tienda.
 */
final class Inventario
{
    /** @var list<array{codigo: string, descripcion: string, categoria: string, existencias: int, bodega: string}> */
    private array $articulos;

    public function __construct(string $rutaJson)
    {
        if (! is_file($rutaJson)) {
            throw new RuntimeException('No se encontro el inventario heredado en '.$rutaJson);
        }

        $contenido = file_get_contents($rutaJson);

        if ($contenido === false) {
            throw new RuntimeException('No se pudo leer el inventario heredado.');
        }

        /** @var array{articulos?: list<array<string, mixed>>} $datos */
        $datos = json_decode($contenido, true, 512, JSON_THROW_ON_ERROR);
        $articulos = $datos['articulos'] ?? [];

        if ($articulos === []) {
            throw new RuntimeException('El inventario heredado esta vacio.');
        }

        $this->articulos = array_map(static function (array $articulo): array {
            $existencias = $articulo['existencias'] ?? null;
            if (is_string($existencias) && preg_match('/^-?\d+$/', $existencias) === 1) {
                $existencias = (int) $existencias;
            }

            if (! is_int($existencias) || $existencias < 0) {
                throw new RuntimeException('Existencias invalidas para el articulo '.(string) ($articulo['codigo'] ?? ''));
            }

            return [
                'codigo' => (string) ($articulo['codigo'] ?? ''),
                'descripcion' => (string) ($articulo['descripcion'] ?? ''),
                'categoria' => (string) ($articulo['categoria'] ?? ''),
                'existencias' => $existencias,
                'bodega' => (string) ($articulo['bodega'] ?? 'BOD-CENTRAL'),
            ];
        }, $articulos);
    }

    /**
     * Operacion publica del WSDL. SoapServer la expone como ListarInventario.
     *
     * @return array{articulo: list<array{codigo: string, descripcion: string, categoria: string, existencias: int, bodega: string}>}
     */
    public function ListarInventario(): array
    {
        // Hook de demostracion/pruebas: permite verificar que SoapServer responde
        // con un SOAP Fault (y no con una pagina de error) ante un fallo interno.
        if (getenv('HEREDADO_FORZAR_FALLO') === '1') {
            throw new RuntimeException('Fallo simulado del inventario heredado.');
        }

        return ['articulo' => $this->articulos];
    }

    /**
     * @return list<array{codigo: string, descripcion: string, categoria: string, existencias: int, bodega: string}>
     */
    public function articulos(): array
    {
        return $this->articulos;
    }
}
