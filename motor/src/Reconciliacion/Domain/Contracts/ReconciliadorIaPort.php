<?php

declare(strict_types=1);

namespace Src\Reconciliacion\Domain\Contracts;

/**
 * Puerto hacia el modelo de inteligencia artificial.
 *
 * Devuelve la propuesta sin validar. La validacion contra
 * resources/esquemas/reconciliacion.json ocurre en ReconciliadorService.
 */
interface ReconciliadorIaPort
{
    /**
     * @param  array{codigo: string, descripcion: string, categoria: string, existencias: int, bodega: string}  $articulo
     * @param  list<array{id: int, sku: string, nombre: string, categorias: list<string>}>  $candidatos
     * @return array<string, mixed>
     */
    public function proponer(array $articulo, array $candidatos): array;
}
