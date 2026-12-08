<?php

declare(strict_types=1);

namespace Src\Reconciliacion\Domain\Contracts;

/**
 * Puerto de persistencia para la reconciliacion de inventario.
 */
interface ReconciliacionRepositoryPort
{
    /**
     * @return list<array{
     *     id: int,
     *     id_tienda: int,
     *     sku: string,
     *     nombre: string,
     *     tipo: string,
     *     existencias: int|null,
     *     categorias: list<string>,
     * }>
     */
    public function listarProductos(): array;

    /**
     * @return array{
     *     id: int,
     *     id_producto: int|null,
     *     estado: string,
     *     existencias_anteriores: int|null,
     *     existencias_nuevas: int|null,
     *     contrato: array<string, mixed>,
     * }
     */
    public function buscarPorId(int $id): array;

    /**
     * @return array{
     *     id: int,
     *     id_tienda: int,
     *     sku: string,
     *     tipo: string,
     *     existencias: int|null,
     * }|null
     */
    public function buscarProductoPorId(int $id): ?array;

    /**
     * @return array{
     *     id: int,
     *     id_tienda: int,
     *     sku: string,
     *     tipo: string,
     *     existencias: int|null,
     * }
     */
    public function bloquearParaAprobacion(int $id, int $productoId): array;

    /**
     * @return array<string, mixed>
     */
    public function confirmarAprobacion(int $id, int $productoId, int $anteriores, int $nuevas, ?int $userId): array;

    /**
     * @return array<string, mixed>
     */
    public function rechazar(int $id, ?int $userId): array;

    public function validarParaReversion(int $id, int $productoId): void;

    /**
     * @return array<string, mixed>
     */
    public function confirmarReversion(int $id, int $productoId, int $anteriores, ?int $userId): array;

    /**
     * @param  array{codigo_articulo: string, id_producto: int|null, confianza: float, justificacion: string, origen: string}  $propuesta
     * @param  array<string, mixed>  $articulo
     */
    public function crearRegistroAplicacion(
        array $propuesta,
        array $articulo,
        int $productoId,
        ?int $anteriores,
        int $nuevas,
        string $runId,
    ): int;

    public function confirmarAplicacion(
        int $reconciliacionId,
        int $productoId,
        ?int $anteriores,
        int $nuevas,
        ?int $userId,
    ): void;

    /**
     * @param  array{codigo_articulo: string, id_producto: int|null, confianza: float, justificacion: string, origen: string}  $propuesta
     * @param  array<string, mixed>  $articulo
     */
    public function guardarPendiente(array $propuesta, array $articulo, int $existenciasNuevas, string $runId): void;

    public function registrarBitacora(string $sistema, string $estado, ?int $codigoHttp, string $error): void;
}
