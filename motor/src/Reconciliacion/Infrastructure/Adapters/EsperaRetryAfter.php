<?php

declare(strict_types=1);

namespace Src\Reconciliacion\Infrastructure\Adapters;

use Illuminate\Http\Client\Response;

/**
 * Espera indicada por la cabecera Retry-After (apartado 4.3.6).
 *
 * Acepta segundos ("30") o una fecha HTTP ("Wed, 21 Oct 2026 07:28:00 GMT").
 * El dormidor es inyectable para que las pruebas no esperen de verdad.
 */
final class EsperaRetryAfter
{
    /** @var callable(int): void */
    private $dormir;

    public function __construct(?callable $dormir = null)
    {
        $this->dormir = $dormir ?? static function (int $segundos): void {
            sleep($segundos);
        };
    }

    public function esperarSegunRespuesta(Response $respuesta, int $porDefecto = 1, int $maximo = 60): int
    {
        $segundos = $this->segundos($respuesta->header('Retry-After'), $porDefecto, $maximo);

        ($this->dormir)($segundos);

        return $segundos;
    }

    public function segundos(?string $valor, int $porDefecto = 1, int $maximo = 60): int
    {
        $valor = trim((string) $valor);

        if ($valor === '') {
            return $this->acotar($porDefecto, $maximo);
        }

        if (preg_match('/^\d+$/', $valor) === 1) {
            return $this->acotar((int) $valor, $maximo);
        }

        $marca = strtotime($valor);

        if ($marca === false) {
            return $this->acotar($porDefecto, $maximo);
        }

        return $this->acotar($marca - time(), $maximo);
    }

    private function acotar(int $segundos, int $maximo): int
    {
        return max(1, min($maximo, $segundos));
    }
}
