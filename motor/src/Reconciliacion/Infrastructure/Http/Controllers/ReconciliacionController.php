<?php

declare(strict_types=1);

namespace Src\Reconciliacion\Infrastructure\Http\Controllers;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Src\Reconciliacion\Application\ReconciliadorService;
use Src\Reconciliacion\Infrastructure\Persistence\Models\ReconciliacionModel;
use Src\Shared\Infrastructure\Http\ApiController;

class ReconciliacionController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $query = ReconciliacionModel::query()->orderByDesc('id');

        if ($request->filled('estado')) {
            $estado = (string) $request->query('estado');
            $permitidos = ['pendiente', 'aprobada', 'rechazada'];

            if (! in_array($estado, $permitidos, true)) {
                return $this->errorResponse('validacion', 'Los datos de la peticion no son validos.', [[
                    'campo' => 'estado',
                    'mensaje' => 'Debe ser uno de: '.implode(', ', $permitidos).'.',
                ]], 422);
            }

            $query->where('estado', $estado);
        }

        if ($request->filled('codigo_articulo')) {
            $query->where('codigo_articulo', (string) $request->query('codigo_articulo'));
        }

        return $this->paginar(
            $request,
            $query,
            '/reconciliaciones',
            static fn (ReconciliacionModel $r): array => $r->toContractArray(),
        );
    }

    public function ejecutar(Request $request, ReconciliadorService $servicio): JsonResponse
    {
        $resumen = $servicio->ejecutar($this->usuarioId($request));

        $status = ! ($resumen['ejecutada'] ?? false)
            ? 502
            : (($resumen['errores'] ?? 0) > 0 ? 207 : 200);

        return response()->json($resumen, $status);
    }

    public function aprobar(Request $request, int $id, ReconciliadorService $servicio): JsonResponse
    {
        try {
            $datos = $servicio->aprobar($id, $this->usuarioId($request));
        } catch (ModelNotFoundException) {
            return $this->errorResponse('no_encontrado', 'La propuesta no existe.', [], 404);
        } catch (\DomainException $e) {
            $codigo = str_contains($e->getMessage(), 'no existe') ? 'no_encontrado' : 'conflicto';
            $status = $codigo === 'no_encontrado' ? 404 : 409;

            return $this->errorResponse($codigo, $e->getMessage(), [], $status);
        } catch (\Throwable $e) {
            return $this->errorResponse('error_externo', 'No se pudo actualizar el inventario en la tienda.', ['detalle' => $e->getMessage()], 502);
        }

        return response()->json($datos);
    }

    public function rechazar(Request $request, int $id, ReconciliadorService $servicio): JsonResponse
    {
        try {
            $datos = $servicio->rechazar($id, $this->usuarioId($request));
        } catch (ModelNotFoundException) {
            return $this->errorResponse('no_encontrado', 'La propuesta no existe.', [], 404);
        } catch (\DomainException $e) {
            $codigo = str_contains($e->getMessage(), 'no existe') ? 'no_encontrado' : 'conflicto';
            $status = $codigo === 'no_encontrado' ? 404 : 409;

            return $this->errorResponse($codigo, $e->getMessage(), [], $status);
        }

        return response()->json($datos);
    }

    public function revertir(Request $request, int $id, ReconciliadorService $servicio): JsonResponse
    {
        $usuario = $request->user();

        if ($usuario !== null && ! $usuario->esAdministrador()) {
            $registro = ReconciliacionModel::query()->find($id);

            if ($registro === null) {
                return $this->errorResponse('no_encontrado', 'La propuesta no existe.', [], 404);
            }

            if ($registro->decidido_por !== null && (int) $registro->decidido_por !== (int) $usuario->getAuthIdentifier()) {
                return $this->errorResponse(
                    'prohibido',
                    'Solo el usuario que tomo la decision o un administrador puede revertirla.',
                    [],
                    403,
                );
            }
        }

        try {
            $datos = $servicio->revertir($id, $this->usuarioId($request));
        } catch (ModelNotFoundException) {
            return $this->errorResponse('no_encontrado', 'La propuesta no existe.', [], 404);
        } catch (\DomainException $e) {
            $codigo = str_contains($e->getMessage(), 'no existe') ? 'no_encontrado' : 'conflicto';
            $status = $codigo === 'no_encontrado' ? 404 : 409;

            return $this->errorResponse($codigo, $e->getMessage(), [], $status);
        } catch (\Throwable $e) {
            return $this->errorResponse('error_externo', 'No se pudo actualizar el inventario en la tienda.', ['detalle' => $e->getMessage()], 502);
        }

        return response()->json($datos);
    }

    /**
     * Identificador del usuario autenticado, si la capa de auth (persona B)
     * ya esta conectada. Sin auth, la reconciliacion se audita sin usuario.
     */
    private function usuarioId(Request $request): ?int
    {
        $id = $request->user()?->getAuthIdentifier();

        return $id !== null ? (int) $id : null;
    }
}