<?php

declare(strict_types=1);

namespace Src\Reconciliacion\Domain\Contracts;

/**
 * Puerto hacia WooCommerce para actualizar existencias.
 *
 * El identificador es el id del producto en la tienda (`productos.id_tienda`),
 * no el id interno del motor.
 */
interface ActualizadorExistenciasPort
{
    public function actualizarExistencias(int $idTienda, int $existencias): void;
}
