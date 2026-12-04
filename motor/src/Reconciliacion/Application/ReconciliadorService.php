<?php

declare(strict_types=1);

namespace Src\Reconciliacion\Application;

use Illuminate\Support\Str;
use Src\Catalogo\Productos\Infrastructure\Persistence\Models\ProductoModel;
use Src\Integracion\Bitacora\Infrastructure\Persistence\Models\BitacoraModel;
use Src\Reconciliacion\Domain\Contracts\ActualizadorExistenciasPort;
use Src\Reconciliacion\Domain\Contracts\InventarioHeredadoPort;
use Src\Reconciliacion\Domain\Contracts\ReconciliadorIaPort;
use Src\Reconciliacion\Domain\Servicios\ValidadorEsquemaReconciliacion;
use Src\Reconciliacion\Infrastructure\Persistence\Models\ReconciliacionDecisionModel;
use Src\Reconciliacion\Infrastructure\Persistence\Models\ReconciliacionModel;
use Throwable;

/**
 * Orquesta la reconciliacion de inventario (Proyecto Integrador, apartado 4.2).
 *
 * Flujo:
 *   1. Trae el inventario heredado.
 *   2. Empareja por SKU sin IA.
 *   3. Para los que quedan, pide una propuesta a la IA y la valida.
 *   4. Confianza >= umbral: aplica; menor: cola de revision.
 */
final class ReconciliadorService
{
    public function __construct(
        private readonly InventarioHeredadoPort $inventario,
        private readonly ReconciliadorIaPort $ia,
        private readonly ActualizadorExistenciasPort $existencias,
        private readonly ValidadorEsquemaReconciliacion $validador,
    ) {
    }

    /**
     * @return array<string, mixed> resumen de la ejecucion
     */
    public function ejecutar(?int $userId = null): array
    {
        $runId = (string) Str::uuid();
        $resumen = [
            'ejecutada' => false,
            'run_id' => $runId,
            'articulos' => 0,
            'por_sku' => 0,
            'propuestas_ia' => 0,
            'aplicadas' => 0,
            'pendientes' => 0,
            'descartadas' => 0,
            'errores' => 0,
        ];

        try {
            $articulos = $this->inventario->listarInventario();
        } catch (Throwable $e) {
            // Un SOAP Fault no tumba el motor: se registra y se informa.
            $this->bitacora('heredado', 'fallo', null, $e->getMessage());
            $resumen['errores']++;

            return $resumen;
        }

        $resumen['ejecutada'] = true;

        $productos = ProductoModel::query()->orderBy('id')->get();
        /** @var array<string, ProductoModel> $porSku */
        $porSku = $productos->keyBy(static fn (ProductoModel $p): string => (string) $p->sku)->all();
        $candidatos = $this->candidatos($productos);

        foreach ($articulos as $articulo) {
            $resumen['articulos']++;
            $codigo = (string) ($articulo['codigo'] ?? '');

            // 4.2.2: primero, y sin IA, codigo == SKU.
            if (isset($porSku[$codigo])) {
                $resumen['por_sku']++;
                $producto = $porSku[$codigo];

                $this->registrarYAplicar([
                    'codigo_articulo' => $codigo,
                    'id_producto' => (int) $producto->id,
                    'confianza' => 1.0,
                    'justificacion' => 'Coincidencia exacta entre codigo heredado y SKU.',
                    'origen' => 'sku',
                ], $articulo, $producto, $runId, $userId, $resumen);

                continue;
            }

            $resumen['propuestas_ia']++;

            try {
                $salida = $this->ia->proponer($articulo, $candidatos);
            } catch (Throwable $e) {
                $this->bitacora('ia', 'fallo', null, $e->getMessage());
                $resumen['errores']++;

                continue;
            }

            $errores = $this->validador->validar($salida);

            if ($errores !== []) {
                $this->bitacora('ia', 'fallo', null, 'Propuesta descartada: '.implode(' ', $errores));
                $resumen['descartadas']++;

                continue;
            }

            if ((string) ($salida['codigo_articulo'] ?? '') !== $codigo) {
                $this->bitacora('ia', 'fallo', null, 'Propuesta descartada: el codigo no coincide con el articulo enviado.');
                $resumen['descartadas']++;

                continue;
            }

            $idProducto = $salida['id_producto'] !== null ? (int) $salida['id_producto'] : null;
            $producto = $idProducto !== null
                ? $productos->first(static fn (ProductoModel $p): bool => (int) $p->id === $idProducto)
                : null;

            if ($idProducto !== null && $producto === null) {
                $this->bitacora('ia', 'fallo', null, 'Propuesta descartada: id_producto inexistente.');
                $resumen['descartadas']++;

                continue;
            }

            $propuesta = [
                'codigo_articulo' => $codigo,
                'id_producto' => $producto?->id,
                'confianza' => (float) $salida['confianza'],
                'justificacion' => (string) $salida['justificacion'],
                'origen' => 'ia',
            ];

            // 4.2.5: umbral de confianza.
            if ($propuesta['confianza'] >= $this->umbral() && $producto !== null) {
                $this->registrarYAplicar($propuesta, $articulo, $producto, $runId, $userId, $resumen);

                continue;
            }

            $this->crearPendiente($propuesta, $articulo, $runId);
            $resumen['pendientes']++;
        }

        return $resumen;
    }

    /**
     * @return array<string, mixed>
     */
    public function aprobar(int $id, ?int $userId = null): array
    {
        $registro = $this->buscar($id);

        if (! $registro->estaPendiente()) {
            throw new \DomainException('Solo se puede aprobar una propuesta pendiente.');
        }

        if ($registro->id_producto === null) {
            throw new \DomainException('La propuesta no tiene un producto asociado; debe rechazarse.');
        }

        $producto = ProductoModel::query()->findOrFail($registro->id_producto);
        $anteriores = $producto->existencias;
        $nuevas = (int) $registro->existencias_nuevas;

        $this->existencias->actualizarExistencias((int) $producto->id_tienda, $nuevas);
        $producto->update(['existencias' => $nuevas]);

        $registro->update([
            'estado' => 'aprobada',
            'existencias_anteriores' => $anteriores,
            'existencias_nuevas' => $nuevas,
            'decidido_por' => $userId,
            'decidido_en' => now(),
        ]);

        $this->registrarDecision($registro, $userId, 'aprobar', 'pendiente', 'aprobada');

        return $registro->fresh()?->toContractArray() ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    public function rechazar(int $id, ?int $userId = null): array
    {
        $registro = $this->buscar($id);

        if (! $registro->estaPendiente()) {
            throw new \DomainException('Solo se puede rechazar una propuesta pendiente.');
        }

        $registro->update([
            'estado' => 'rechazada',
            'decidido_por' => $userId,
            'decidido_en' => now(),
        ]);

        $this->registrarDecision($registro, $userId, 'rechazar', 'pendiente', 'rechazada');

        return $registro->fresh()?->toContractArray() ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    public function revertir(int $id, ?int $userId = null): array
    {
        $registro = $this->buscar($id);

        if (! $registro->estaAprobada()) {
            throw new \DomainException('Solo se puede revertir una propuesta aprobada.');
        }

        if ($registro->id_producto === null || $registro->existencias_anteriores === null) {
            throw new \DomainException('La propuesta no guarda las existencias anteriores.');
        }

        $producto = ProductoModel::query()->findOrFail($registro->id_producto);
        $anteriores = (int) $registro->existencias_anteriores;

        $this->existencias->actualizarExistencias((int) $producto->id_tienda, $anteriores);
        $producto->update(['existencias' => $anteriores]);

        // Vuelve a la cola: queda pendiente de una nueva decision.
        $registro->update([
            'estado' => 'pendiente',
            'decidido_por' => null,
            'decidido_en' => null,
        ]);

        $this->registrarDecision($registro, $userId, 'revertir', 'aprobada', 'pendiente', $anteriores);

        return $registro->fresh()?->toContractArray() ?? [];
    }

    private function buscar(int $id): ReconciliacionModel
    {
        $registro = ReconciliacionModel::query()->find($id);

        if ($registro === null) {
            throw new \Illuminate\Database\Eloquent\ModelNotFoundException('Propuesta de reconciliacion no encontrada.');
        }

        return $registro;
    }

    /**
     * @param  array{codigo_articulo: string, id_producto: int|null, confianza: float, justificacion: string, origen: string}  $propuesta
     * @param  array<string, mixed>  $articulo
     * @param  array<string, mixed>  $resumen
     */
    private function registrarYAplicar(
        array $propuesta,
        array $articulo,
        ProductoModel $producto,
        string $runId,
        ?int $userId,
        array &$resumen,
    ): void {
        $anteriores = $producto->existencias;
        $nuevas = (int) ($articulo['existencias'] ?? 0);

        $registro = ReconciliacionModel::create([
            'codigo_articulo' => (string) $articulo['codigo'],
            'descripcion' => (string) ($articulo['descripcion'] ?? ''),
            'categoria' => $articulo['categoria'] ?? null,
            'bodega' => $articulo['bodega'] ?? null,
            'id_producto' => (int) $producto->id,
            'confianza' => $propuesta['confianza'],
            'justificacion' => $propuesta['justificacion'],
            'estado' => 'aprobada',
            'origen' => $propuesta['origen'],
            'existencias_anteriores' => $anteriores,
            'existencias_nuevas' => $nuevas,
            'run_id' => $runId,
            'decidido_por' => $userId,
            'decidido_en' => now(),
        ]);

        try {
            $this->existencias->actualizarExistencias((int) $producto->id_tienda, $nuevas);
        } catch (Throwable $e) {
            $registro->update(['estado' => 'pendiente', 'decidido_por' => null, 'decidido_en' => null]);
            $this->bitacora('tienda', 'fallo', null, 'No se pudo actualizar existencias: '.$e->getMessage());
            $resumen['errores']++;

            return;
        }

        $producto->update(['existencias' => $nuevas]);

        $this->registrarDecision($registro, $userId, 'aplicar', 'propuesta', 'aprobada');
        $resumen['aplicadas']++;
    }

    /**
     * @param  array{codigo_articulo: string, id_producto: int|null, confianza: float, justificacion: string, origen: string}  $propuesta
     * @param  array<string, mixed>  $articulo
     */
    private function crearPendiente(array $propuesta, array $articulo, string $runId): ReconciliacionModel
    {
        return ReconciliacionModel::create([
            'codigo_articulo' => (string) $articulo['codigo'],
            'descripcion' => (string) ($articulo['descripcion'] ?? ''),
            'categoria' => $articulo['categoria'] ?? null,
            'bodega' => $articulo['bodega'] ?? null,
            'id_producto' => $propuesta['id_producto'],
            'confianza' => $propuesta['confianza'],
            'justificacion' => $propuesta['justificacion'],
            'estado' => 'pendiente',
            'origen' => $propuesta['origen'],
            'existencias_anteriores' => null,
            'existencias_nuevas' => (int) ($articulo['existencias'] ?? 0),
            'run_id' => $runId,
        ]);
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

    /**
     * @param  \Illuminate\Support\Collection<int, ProductoModel>  $productos
     * @return list<array{id: int, sku: string, nombre: string, categorias: list<string>}>
     */
    private function candidatos(\Illuminate\Support\Collection $productos): array
    {
        return $productos
            ->map(static fn (ProductoModel $p): array => [
                'id' => (int) $p->id,
                'sku' => (string) $p->sku,
                'nombre' => (string) $p->nombre,
                'categorias' => array_values($p->categorias ?? []),
            ])
            ->values()
            ->all();
    }

    private function umbral(): float
    {
        return (float) config('services.reconciliacion.umbral_confianza', 0.85);
    }

    private function bitacora(string $sistema, string $estado, ?int $codigoHttp, string $error): void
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
}
