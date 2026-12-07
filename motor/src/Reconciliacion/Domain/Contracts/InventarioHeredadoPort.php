<?php

declare(strict_types=1);

namespace Src\Reconciliacion\Domain\Contracts;

/**
 * Puerto hacia el sistema heredado.
 *
 * La implementacion real usa SoapClient; las pruebas usan un doble que puede
 * lanzar una excepcion para simular un SOAP Fault.
 */
interface InventarioHeredadoPort
{
    /**
     * @return list<array{codigo: string, descripcion: string, categoria: string, existencias: int, bodega: string}>
     */
    public function listarInventario(): array;
}
