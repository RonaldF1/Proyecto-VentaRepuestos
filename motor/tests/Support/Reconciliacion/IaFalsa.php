<?php

declare(strict_types=1);

namespace Tests\Support\Reconciliacion;

use LogicException;
use Src\Reconciliacion\Domain\Contracts\ReconciliadorIaPort;
use Throwable;

/**
 * Doble del modelo de IA. Registra cuantas veces se le llama y falla a
 * proposito cuando la prueba espera que no se use.
 */
final class IaFalsa implements ReconciliadorIaPort
{
    public int $llamadas = 0;

    /** @var list<array{articulo: array<string, mixed>, candidatos: array<int, mixed>}> */
    public array $peticiones = [];

    /**
     * @param  array<string, mixed>|null  $respuesta
     */
    public function __construct(
        private readonly ?array $respuesta = null,
        private readonly ?Throwable $error = null,
    ) {
    }

    public function proponer(array $articulo, array $candidatos): array
    {
        $this->llamadas++;
        $this->peticiones[] = ['articulo' => $articulo, 'candidatos' => $candidatos];

        if ($this->error !== null) {
            throw $this->error;
        }

        if ($this->respuesta === null) {
            throw new LogicException('La IA no debia ser llamada para este articulo.');
        }

        return $this->respuesta;
    }
}
