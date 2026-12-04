<?php

declare(strict_types=1);

namespace Tests\Support\Reconciliacion;

use Src\Reconciliacion\Domain\Contracts\ActualizadorExistenciasPort;
use Throwable;

/**
 * Doble de la tienda: guarda cada actualizacion de existencias para poder
 * comprobar que se llamo (o que no se llamo) y con que valores.
 */
final class ExistenciasFalsas implements ActualizadorExistenciasPort
{
    /** @var list<array{0: int, 1: int}> */
    public array $llamadas = [];

    public function __construct(private readonly ?Throwable $error = null)
    {
    }

    public function actualizarExistencias(int $idTienda, int $existencias): void
    {
        $this->llamadas[] = [$idTienda, $existencias];

        if ($this->error !== null) {
            throw $this->error;
        }
    }
}
