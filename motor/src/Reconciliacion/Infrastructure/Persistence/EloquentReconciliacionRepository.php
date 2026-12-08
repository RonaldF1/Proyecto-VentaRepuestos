<?php

declare(strict_types=1);

namespace Src\Reconciliacion\Infrastructure\Persistence;

use DomainException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Src\Catalogo\Productos\Infrastructure\Persistence\Models\ProductoModel;
use Src\Integracion\Bitacora\Infrastructure\Persistence\Models\BitacoraModel;
use Src\Reconciliacion\Domain\Contracts\ReconciliacionRepositoryPort;
use Src\Reconciliacion\Infrastructure\Persistence\Models\ReconciliacionDecisionModel;
use Src\Reconciliacion\Infrastructure\Persistence\Models\ReconciliacionModel;
use Throwable;

final class EloquentReconciliacionRepository implements ReconciliacionRepositoryPort
{
    public function listarProductos(): array
    {
        return ProductoModel::query()
            ->select(['id', 'id_tienda', 'sku', 'nombre', 'tipo', 'existencias', 'categorias'])
            ->orderBy('id')
            ->get()
            ->map(static fn (ProductoModel $p): array => [
                'id' => (int) $p->id,
                'id_tienda' => (int) $p->id_tienda,
                'sku' => (string) $p->sku,
                'nombre' => (string) $p->nombre,
                'tipo' => (string) $p->tipo,
                'existencias' => $p->existencias !== null ? (int) $p->existencias : null,
                'categorias' => array_values($p->categorias ?? []),
            ])
            ->values()
            ->all();
    }

    public function buscarPorId(int $id): array
    {
        $registro = $this->buscarModelo($id);

        return [
            'id' => (int) $registro->id,
            'id_producto' => $registro->id_producto !== null ? (int) $registro->id_producto : null,
            'estado' => (string) $registro->estado,
            'existencias_anteriores' => $registro->existencias_anteriores !== null ? (int) $registro->existencias_anteriores : null,
            'existencias_nuevas' => $registro->existencias_nuevas !== null ? (int) $registro->existencias_nuevas : null,
            'contrato' => $registro->toContractArray(),
        ];
    }

    public function buscarProductoPorId(int $id): ?array
    {
        $producto = ProductoModel::query()
            ->select(['id', 'id_tienda', 'sku', 'tipo', 'existencias'])
            ->find($id);

        return $producto !== null ? $this->mapearProducto($producto) : null;
    }

    public function bloquearParaAprobacion(int $id, int $productoId): array
    {
        return DB::transaction(function () use ($id, $productoId): array {
            [, $producto] = $this->bloquearPropuestaYProducto($id, $productoId, 'pendiente');

            return $this->mapearProducto($producto);
        });
    }

    public function confirmarAprobacion(int $id, int $productoId, int $anteriores, int $nuevas, ?int $userId): array
    {
        DB::transaction(function () use ($id, $productoId, $anteriores, $nuevas, $userId): void {
            [$actual, $producto] = $this->bloquearPropuestaYProducto($id, $productoId, 'pendiente');

            if ($this->normalizarEntero($producto->existencias) !== $anteriores) {
                throw new DomainException('Las existencias del producto cambiaron durante la aprobacion; se evito sobrescribir el stock.');
            }

            $producto->update(['existencias' => $nuevas]);
            $actual->update([
                'estado' => 'aprobada',
                'existencias_anteriores' => $anteriores,
                'existencias_nuevas' => $nuevas,
                'decidido_por' => $userId,
                'decidido_en' => now(),
            ]);
            $this->registrarDecision($actual, $userId, 'aprobar', 'pendiente', 'aprobada');
        });

        return $this->buscarModelo($id)->toContractArray();
    }

    public function rechazar(int $id, ?int $userId): array
    {
        DB::transaction(function () use ($id, $userId): void {
            $registro = ReconciliacionModel::query()->lockForUpdate()->find($id);
            if ($registro === null) {
                throw new ModelNotFoundException('Propuesta de reconciliacion no encontrada.');
            }

            if (! $registro->estaPendiente()) {
                throw new DomainException('Solo se puede rechazar una propuesta pendiente.');
            }

            $registro->update([
                'estado' => 'rechazada',
                'decidido_por' => $userId,
                'decidido_en' => now(),
            ]);

            $this->registrarDecision($registro, $userId, 'rechazar', 'pendiente', 'rechazada');
        });

        return $this->buscarModelo($id)->toContractArray();
    }

    public function validarParaReversion(int $id, int $productoId): void
    {
        DB::transaction(function () use ($id, $productoId): void {
            [$actual, $producto] = $this->bloquearPropuestaYProducto($id, $productoId, 'aprobada');
            $this->verificarExistenciasSinCambios($producto, $actual);
        });
    }

    public function confirmarReversion(int $id, int $productoId, int $anteriores, ?int $userId): array
    {
        DB::transaction(function () use ($id, $productoId, $anteriores, $userId): void {
            [$actual, $producto] = $this->bloquearPropuestaYProducto($id, $productoId, 'aprobada');
            $this->verificarExistenciasSinCambios($producto, $actual);

            $producto->update(['existencias' => $anteriores]);
            $actual->update([
                'estado' => 'pendiente',
                'decidido_por' => null,
                'decidido_en' => null,
            ]);

            $this->registrarDecision($actual, $userId, 'revertir', 'aprobada', 'pendiente', $anteriores);
        });

        return $this->buscarModelo($id)->toContractArray();
    }

    public function crearRegistroAplicacion(
        array $propuesta,
        array $articulo,
        int $productoId,
        ?int $anteriores,
        int $nuevas,
        string $runId,
    ): int {
        $registro = ReconciliacionModel::create([
            'codigo_articulo' => (string) $articulo['codigo'],
            'descripcion' => (string) ($articulo['descripcion'] ?? ''),
            'categoria' => $articulo['categoria'] ?? null,
            'bodega' => $articulo['bodega'] ?? null,
            'id_producto' => $productoId,
            'confianza' => $propuesta['confianza'],
            'justificacion' => $propuesta['justificacion'],
            'estado' => 'pendiente',
            'origen' => $propuesta['origen'],
            'existencias_anteriores' => $anteriores,
            'existencias_nuevas' => $nuevas,
            'run_id' => $runId,
        ]);

        return (int) $registro->id;
    }

    public function confirmarAplicacion(
        int $reconciliacionId,
        int $productoId,
        ?int $anteriores,
        int $nuevas,
        ?int $userId,
    ): void {
        DB::transaction(function () use ($reconciliacionId, $productoId, $anteriores, $nuevas, $userId): void {
            ProductoModel::query()->whereKey($productoId)->update(['existencias' => $nuevas]);
            $registro = $this->buscarModelo($reconciliacionId);
            $registro->update([
                'estado' => 'aprobada',
                'existencias_anteriores' => $anteriores,
                'existencias_nuevas' => $nuevas,
                'decidido_por' => $userId,
                'decidido_en' => now(),
            ]);
            $this->registrarDecision($registro, $userId, 'aplicar', 'pendiente', 'aprobada');
        });
    }

    public function guardarPendiente(array $propuesta, array $articulo, int $existenciasNuevas, string $runId): void
    {
        $consulta = ReconciliacionModel::query()
            ->where('codigo_articulo', (string) $articulo['codigo'])
            ->where('estado', 'pendiente');

        if ($propuesta['id_producto'] === null) {
            $consulta->whereNull('id_producto');
        } else {
            $consulta->where('id_producto', (int) $propuesta['id_producto']);
        }

        $existente = $consulta->latest('id')->first();
        $datos = [
            'descripcion' => (string) ($articulo['descripcion'] ?? ''),
            'categoria' => $articulo['categoria'] ?? null,
            'bodega' => $articulo['bodega'] ?? null,
            'id_producto' => $propuesta['id_producto'],
            'confianza' => $propuesta['confianza'],
            'justificacion' => $propuesta['justificacion'],
            'origen' => $propuesta['origen'],
            'existencias_nuevas' => $existenciasNuevas,
            'run_id' => $runId,
        ];

        if ($existente !== null) {
            $existente->update($datos);

            return;
        }

        ReconciliacionModel::create(array_merge($datos, [
            'codigo_articulo' => (string) $articulo['codigo'],
            'estado' => 'pendiente',
            'existencias_anteriores' => null,
        ]));
    }

    public function registrarBitacora(string $sistema, string $estado, ?int $codigoHttp, string $error): void
    {
        try {
            BitacoraModel::create([
                'fecha' => now(),
                'direccion' => 'saliente',
                'sistema' => $sistema,
                'operacion' => 'reconciliar_inventario',
                'estado' => $estado,
                'codigo_http' => $codigoHttp,
                'intentos' => 1,
                'duracion_ms' => 0,
                'correlacion' => 'reconciliacion',
                'error' => $error,
            ]);
        } catch (Throwable) {
            // La bitacora nunca debe tumbar la reconciliacion.
        }
    }

    /**
     * Bloquea en orden deterministico la propuesta y su producto validando el estado esperado.
     *
     * @return array{0: ReconciliacionModel, 1: ProductoModel}
     */
    private function bloquearPropuestaYProducto(int $id, int $productoId, string $estadoEsperado): array
    {
        $actual = ReconciliacionModel::query()->lockForUpdate()->find($id);
        $cumpleEstado = $estadoEsperado === 'pendiente'
            ? ($actual !== null && $actual->estaPendiente())
            : ($actual !== null && $actual->estaAprobada());

        if (! $cumpleEstado) {
            throw new DomainException(
                $estadoEsperado === 'pendiente'
                    ? 'Solo se puede aprobar una propuesta pendiente.'
                    : 'Solo se puede revertir una propuesta aprobada.'
            );
        }

        $producto = ProductoModel::query()->whereKey($productoId)->lockForUpdate()->first();
        if ($producto === null) {
            throw new DomainException('El producto asociado a la propuesta ya no existe.');
        }

        return [$actual, $producto];
    }

    private function verificarExistenciasSinCambios(ProductoModel $producto, ReconciliacionModel $actual): void
    {
        if ($this->normalizarEntero($producto->existencias) !== $this->normalizarEntero($actual->existencias_nuevas)) {
            throw new DomainException('Las existencias del producto cambiaron despues de aprobar; no se puede revertir automaticamente.');
        }
    }

    private function buscarModelo(int $id): ReconciliacionModel
    {
        $registro = ReconciliacionModel::query()->find($id);

        if ($registro === null) {
            throw new ModelNotFoundException('Propuesta de reconciliacion no encontrada.');
        }

        return $registro;
    }

    /**
     * @return array{id: int, id_tienda: int, sku: string, tipo: string, existencias: int|null}
     */
    private function mapearProducto(ProductoModel $producto): array
    {
        return [
            'id' => (int) $producto->id,
            'id_tienda' => (int) $producto->id_tienda,
            'sku' => (string) $producto->sku,
            'tipo' => (string) $producto->tipo,
            'existencias' => $producto->existencias !== null ? (int) $producto->existencias : null,
        ];
    }

    private function registrarDecision(
        ReconciliacionModel $registro,
        ?int $userId,
        string $accion,
        string $estadoAnterior,
        string $estadoNuevo,
        ?int $existenciasRestauradas = null,
    ): void {
        ReconciliacionDecisionModel::create([
            'reconciliacion_id' => (int) $registro->id,
            'user_id' => $userId,
            'accion' => $accion,
            'estado_anterior' => $estadoAnterior,
            'estado_nuevo' => $estadoNuevo,
            'existencias_restauradas' => $existenciasRestauradas,
        ]);
    }

    private function normalizarEntero(mixed $valor): ?int
    {
        if (is_int($valor)) {
            return $valor >= 0 ? $valor : null;
        }

        if (is_string($valor) && preg_match('/^\d+$/', $valor) === 1) {
            return (int) $valor;
        }

        return null;
    }
}
