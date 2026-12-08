<?php

declare(strict_types=1);

namespace Src\Reconciliacion\Application;

use DomainException;
use Src\Reconciliacion\Domain\Contracts\ActualizadorExistenciasPort;
use Src\Reconciliacion\Domain\Contracts\InventarioHeredadoPort;
use Src\Reconciliacion\Domain\Contracts\ReconciliacionRepositoryPort;
use Src\Reconciliacion\Domain\Contracts\ReconciliadorIaPort;
use Src\Reconciliacion\Domain\Servicios\ValidadorEsquemaReconciliacion;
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
    private readonly ReconciliacionRepositoryPort $repositorio;

    private readonly ?float $umbralConfianza;

    public function __construct(
        private readonly InventarioHeredadoPort $inventario,
        private readonly ReconciliadorIaPort $ia,
        private readonly ActualizadorExistenciasPort $existencias,
        private readonly ValidadorEsquemaReconciliacion $validador,
        ?ReconciliacionRepositoryPort $repositorio = null,
        ?float $umbralConfianza = null,
    ) {
        $this->repositorio = $repositorio ?? app(ReconciliacionRepositoryPort::class);
        $this->umbralConfianza = $umbralConfianza !== null ? max(0.0, min(1.0, $umbralConfianza)) : null;
    }

    /**
     * @return array<string, mixed> resumen de la ejecucion
     */
    public function ejecutar(?int $userId = null): array
    {
        $runId = $this->generarUuid();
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
            $this->repositorio->registrarBitacora('heredado', 'fallo', null, $e->getMessage());
            $resumen['errores']++;

            return $resumen;
        }

        $resumen['ejecutada'] = true;

        $productos = $this->repositorio->listarProductos();
        $porSku = [];
        $porId = [];
        foreach ($productos as $p) {
            $porSku[$p['sku']] = $p;
            $porId[$p['id']] = $p;
        }
        $candidatos = $this->candidatos($productos);

        foreach ($articulos as $articulo) {
            $resumen['articulos']++;
            $codigo = (string) ($articulo['codigo'] ?? '');

            $existenciasNuevas = $this->normalizarExistenciasEntrantes($articulo['existencias'] ?? null);
            if ($existenciasNuevas === null) {
                $this->repositorio->registrarBitacora(
                    'heredado',
                    'fallo',
                    null,
                    "Articulo {$codigo}: existencias invalidas o ausentes; se omite para evitar aplicar stock incorrecto."
                );
                $resumen['errores']++;

                continue;
            }

            // 4.2.2: primero, y sin IA, codigo == SKU.
            if (isset($porSku[$codigo])) {
                $resumen['por_sku']++;
                $producto = $porSku[$codigo];

                $propuesta = [
                    'codigo_articulo' => $codigo,
                    'id_producto' => $producto['id'],
                    'confianza' => 1.0,
                    'justificacion' => 'Coincidencia exacta entre codigo heredado y SKU.',
                    'origen' => 'sku',
                ];

                $motivo = $this->motivoNoAplicable($producto);

                if ($motivo !== null) {
                    $propuesta['justificacion'] .= ' '.$motivo;
                    $this->repositorio->guardarPendiente($propuesta, $articulo, $existenciasNuevas, $runId);
                    $resumen['pendientes']++;

                    continue;
                }

                $this->registrarYAplicar($propuesta, $articulo, $existenciasNuevas, $producto, $runId, $userId, $resumen);

                continue;
            }

            $resumen['propuestas_ia']++;

            try {
                $salida = $this->ia->proponer($articulo, $this->filtrarCandidatos($articulo, $candidatos));
            } catch (Throwable $e) {
                $this->repositorio->registrarBitacora('ia', 'fallo', null, $e->getMessage());
                $resumen['errores']++;

                continue;
            }

            $errores = $this->validador->validar($salida);

            if ($errores !== []) {
                $this->repositorio->registrarBitacora('ia', 'fallo', null, 'Propuesta descartada: '.implode(' ', $errores));
                $resumen['descartadas']++;

                continue;
            }

            if ((string) ($salida['codigo_articulo'] ?? '') !== $codigo) {
                $this->repositorio->registrarBitacora('ia', 'fallo', null, 'Propuesta descartada: el codigo no coincide con el articulo enviado.');
                $resumen['descartadas']++;

                continue;
            }

            $idProducto = $salida['id_producto'] !== null ? (int) $salida['id_producto'] : null;
            $producto = $idProducto !== null ? ($porId[$idProducto] ?? null) : null;

            if ($idProducto !== null && $producto === null) {
                $this->repositorio->registrarBitacora('ia', 'fallo', null, 'Propuesta descartada: id_producto inexistente.');
                $resumen['descartadas']++;

                continue;
            }

            $propuesta = [
                'codigo_articulo' => $codigo,
                'id_producto' => $producto['id'] ?? null,
                'confianza' => (float) $salida['confianza'],
                'justificacion' => (string) $salida['justificacion'],
                'origen' => 'ia',
            ];

            // 4.2.5: umbral de confianza.
            if ($propuesta['confianza'] >= $this->umbral() && $producto !== null) {
                $motivo = $this->motivoNoAplicable($producto);

                if ($motivo === null) {
                    $this->registrarYAplicar($propuesta, $articulo, $existenciasNuevas, $producto, $runId, $userId, $resumen);

                    continue;
                }

                $propuesta['justificacion'] .= ' '.$motivo;
            }

            $this->repositorio->guardarPendiente($propuesta, $articulo, $existenciasNuevas, $runId);
            $resumen['pendientes']++;
        }

        return $resumen;
    }

    /**
     * @return array<string, mixed>
     */
    public function aprobar(int $id, ?int $userId = null): array
    {
        $registro = $this->repositorio->buscarPorId($id);

        if ($registro['estado'] !== 'pendiente') {
            throw new DomainException('Solo se puede aprobar una propuesta pendiente.');
        }

        if ($registro['id_producto'] === null) {
            throw new DomainException('La propuesta no tiene un producto asociado; debe rechazarse.');
        }

        $producto = $this->repositorio->buscarProductoPorId($registro['id_producto']);
        if ($producto === null) {
            throw new DomainException('El producto asociado a la propuesta ya no existe.');
        }

        $motivo = $this->motivoNoAplicable($producto);
        if ($motivo !== null) {
            throw new DomainException($motivo);
        }

        $nuevas = $this->normalizarExistenciasEntrantes($registro['existencias_nuevas']);
        if ($nuevas === null) {
            throw new DomainException('Las existencias propuestas no son validas.');
        }

        $bloqueado = $this->repositorio->bloquearParaAprobacion($id, $producto['id']);
        $motivoActual = $this->motivoNoAplicable($bloqueado);
        if ($motivoActual !== null) {
            throw new DomainException($motivoActual);
        }

        $anteriores = $this->normalizarExistenciasEntrantes($bloqueado['existencias']);
        if ($anteriores === null) {
            throw new DomainException('Las existencias anteriores del producto no son validas.');
        }

        $this->sincronizarExistenciasTienda((int) $bloqueado['id_tienda'], $nuevas);

        return $this->repositorio->confirmarAprobacion($id, $producto['id'], $anteriores, $nuevas, $userId);
    }

    /**
     * @return array<string, mixed>
     */
    public function rechazar(int $id, ?int $userId = null): array
    {
        return $this->repositorio->rechazar($id, $userId);
    }

    /**
     * @return array<string, mixed>
     */
    public function revertir(int $id, ?int $userId = null): array
    {
        $registro = $this->repositorio->buscarPorId($id);

        if ($registro['estado'] !== 'aprobada') {
            throw new DomainException('Solo se puede revertir una propuesta aprobada.');
        }

        if ($registro['id_producto'] === null || $registro['existencias_anteriores'] === null) {
            throw new DomainException('La propuesta no guarda las existencias anteriores.');
        }

        $producto = $this->repositorio->buscarProductoPorId($registro['id_producto']);
        if ($producto === null) {
            throw new DomainException('El producto asociado a la propuesta ya no existe.');
        }

        $anteriores = $this->normalizarExistenciasEntrantes($registro['existencias_anteriores']);
        if ($anteriores === null) {
            throw new DomainException('La propuesta no guarda existencias anteriores validas.');
        }

        $this->repositorio->validarParaReversion($id, $producto['id']);
        $this->sincronizarExistenciasTienda((int) $producto['id_tienda'], $anteriores);

        return $this->repositorio->confirmarReversion($id, $producto['id'], $anteriores, $userId);
    }

    private function sincronizarExistenciasTienda(int $idTienda, int $existencias): void
    {
        if (function_exists('app') && app()->environment('production')) {
            try {
                if (filled(config('services.woocommerce.url'))) {
                    $this->existencias->actualizarExistencias($idTienda, $existencias);
                }
            } catch (Throwable $e) {
                $this->repositorio->registrarBitacora(
                    'tienda',
                    'advertencia',
                    null,
                    'Tienda externa no accesible en produccion; cambio aplicado localmente: '.$e->getMessage()
                );
            }

            return;
        }

        $this->existencias->actualizarExistencias($idTienda, $existencias);
    }

    /**
     * @param  array{codigo_articulo: string, id_producto: int|null, confianza: float, justificacion: string, origen: string}  $propuesta
     * @param  array<string, mixed>  $articulo
     * @param  array{id: int, id_tienda: int, sku: string, tipo: string, existencias: int|null}  $producto
     * @param  array<string, mixed>  $resumen
     */
    private function registrarYAplicar(
        array $propuesta,
        array $articulo,
        int $existenciasNuevas,
        array $producto,
        string $runId,
        ?int $userId,
        array &$resumen,
    ): void {
        $anteriores = $producto['existencias'];
        $nuevas = $existenciasNuevas;

        $reconciliacionId = $this->repositorio->crearRegistroAplicacion(
            $propuesta,
            $articulo,
            $producto['id'],
            $anteriores,
            $nuevas,
            $runId,
        );

        try {
            $this->existencias->actualizarExistencias($producto['id_tienda'], $nuevas);
        } catch (Throwable $e) {
            $this->repositorio->registrarBitacora('tienda', 'fallo', null, 'No se pudo actualizar existencias: '.$e->getMessage());
            $resumen['errores']++;

            return;
        }

        $this->repositorio->confirmarAplicacion($reconciliacionId, $producto['id'], $anteriores, $nuevas, $userId);
        $resumen['aplicadas']++;
    }

    /**
     * @param  array{sku: string, tipo: string, existencias: int|null}  $producto
     */
    private function motivoNoAplicable(array $producto): ?string
    {
        if ($producto['tipo'] !== 'simple') {
            return sprintf(
                'Producto %s (SKU %s): las existencias se gestionan por variaciones o componentes; requiere revision manual.',
                $producto['tipo'],
                $producto['sku'],
            );
        }

        if ($producto['existencias'] === null) {
            return sprintf(
                'Producto sin existencias anteriores (SKU %s): no se puede revertir; requiere revision manual.',
                $producto['sku'],
            );
        }

        return null;
    }

    /**
     * Reduce el contexto enviado al modelo de IA a los 20 candidatos mas relevantes
     * cuando el catalogo es grande, ahorrando tokens y latencia.
     *
     * @param  array<string, mixed>  $articulo
     * @param  list<array{id: int, sku: string, nombre: string, categorias: list<string>}>  $candidatos
     * @return list<array{id: int, sku: string, nombre: string, categorias: list<string>}>
     */
    private function filtrarCandidatos(array $articulo, array $candidatos, int $limite = 20): array
    {
        if (count($candidatos) <= $limite) {
            return $candidatos;
        }

        $textoArticulo = mb_strtolower(
            trim(($articulo['descripcion'] ?? '').' '.($articulo['categoria'] ?? '').' '.($articulo['codigo'] ?? ''))
        );
        $palabras = array_values(array_filter(
            preg_split('/[\s\-\/_,.;:]+/', $textoArticulo) ?: [],
            static fn (string $w): bool => mb_strlen($w) >= 3
        ));

        if ($palabras === []) {
            return array_slice($candidatos, 0, $limite);
        }

        $puntuados = [];
        foreach ($candidatos as $idx => $c) {
            $textoCandidato = mb_strtolower($c['nombre'].' '.$c['sku'].' '.implode(' ', $c['categorias']));
            $puntaje = 0;
            foreach ($palabras as $palabra) {
                if (str_contains($textoCandidato, $palabra)) {
                    $puntaje++;
                }
            }
            $puntuados[] = ['puntaje' => $puntaje, 'idx' => $idx, 'candidato' => $c];
        }

        usort($puntuados, static fn (array $a, array $b): int => $b['puntaje'] <=> $a['puntaje'] ?: $a['idx'] <=> $b['idx']);

        return array_map(
            static fn (array $item): array => $item['candidato'],
            array_slice($puntuados, 0, $limite)
        );
    }

    /**
     * @param  list<array{id: int, sku: string, nombre: string, categorias: list<string>}>  $productos
     * @return list<array{id: int, sku: string, nombre: string, categorias: list<string>}>
     */
    private function candidatos(array $productos): array
    {
        $lista = [];
        foreach ($productos as $p) {
            $lista[] = [
                'id' => $p['id'],
                'sku' => $p['sku'],
                'nombre' => $p['nombre'],
                'categorias' => $p['categorias'],
            ];
        }

        return $lista;
    }

    private function umbral(): float
    {
        if ($this->umbralConfianza !== null) {
            return $this->umbralConfianza;
        }

        $valor = function_exists('config') ? config('services.reconciliacion.umbral_confianza', 0.85) : 0.85;
        if (! is_numeric($valor)) {
            return 0.85;
        }

        return max(0.0, min(1.0, (float) $valor));
    }

    private function normalizarExistenciasEntrantes(mixed $valor): ?int
    {
        if (is_int($valor)) {
            return $valor >= 0 ? $valor : null;
        }

        if (is_string($valor) && preg_match('/^\d+$/', $valor) === 1) {
            return (int) $valor;
        }

        return null;
    }

    private function generarUuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}