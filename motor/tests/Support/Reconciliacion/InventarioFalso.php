<?php

declare(strict_types=1);

namespace Tests\Support\Reconciliacion;

use Src\Reconciliacion\Domain\Contracts\InventarioHeredadoPort;
use Throwable;

/**
 * Doble del sistema heredado: devuelve los articulos indicados o lanza el
 * error configurado (por ejemplo un SOAP Fault).
 */
final class InventarioFalso implements InventarioHeredadoPort
{
    /**
     * @param  list<array<string, mixed>>  $articulos
     */
    public function __construct(
        private readonly array $articulos = [],
        private readonly ?Throwable $error = null,
    ) {
    }

    public function listarInventario(): array
    {
        if ($this->error !== null) {
            throw $this->error;
        }

        return $this->articulos;
    }
}
