<?php

declare(strict_types=1);

namespace Src\Reconciliacion\Domain\Servicios;

/**
 * Validador del subconjunto de JSON Schema que usa
 * resources/esquemas/reconciliacion.json.
 *
 * No agrega dependencias: interpreta required, additionalProperties, type,
 * minimum/maximum, minLength/maxLength y enum. Si el esquema crece, ampliar
 * este validador y su prueba.
 */
final class ValidadorEsquemaReconciliacion
{
    private const RUTA_ESQUEMA = 'esquemas/reconciliacion.json';

    /**
     * @var array<string, mixed>|null
     */
    private ?array $esquemaCache = null;

    /**
     * @param  array<string, mixed>  $salida
     * @return list<string> errores encontrados; lista vacia si la salida es valida
     */
    public function validar(array $salida): array
    {
        $esquema = $this->esquema();
        $errores = [];

        $propiedades = $esquema['properties'] ?? [];

        foreach ($esquema['required'] ?? [] as $requerida) {
            if (! array_key_exists($requerida, $salida)) {
                $errores[] = "Falta la propiedad obligatoria '{$requerida}'.";
            }
        }

        if (($esquema['additionalProperties'] ?? true) === false) {
            foreach (array_keys($salida) as $clave) {
                if (! array_key_exists($clave, $propiedades)) {
                    $errores[] = "Propiedad no permitida: '{$clave}'.";
                }
            }
        }

        foreach ($propiedades as $nombre => $regla) {
            if (! array_key_exists($nombre, $salida) || ! is_array($regla)) {
                continue;
            }

            $valor = $salida[$nombre];
            $tipos = (array) ($regla['type'] ?? []);

            if ($tipos !== [] && ! $this->cumpleTipo($valor, $tipos)) {
                $errores[] = "La propiedad '{$nombre}' no cumple el tipo esperado (".implode('|', $tipos).').';

                continue;
            }

            if (is_int($valor) || is_float($valor)) {
                if (isset($regla['minimum']) && $valor < $regla['minimum']) {
                    $errores[] = "La propiedad '{$nombre}' es menor que el minimo permitido.";
                }

                if (isset($regla['maximum']) && $valor > $regla['maximum']) {
                    $errores[] = "La propiedad '{$nombre}' supera el maximo permitido.";
                }
            }

            if (is_string($valor)) {
                $largo = mb_strlen($valor);

                if (isset($regla['minLength']) && $largo < $regla['minLength']) {
                    $errores[] = "La propiedad '{$nombre}' es mas corta de lo permitido.";
                }

                if (isset($regla['maxLength']) && $largo > $regla['maxLength']) {
                    $errores[] = "La propiedad '{$nombre}' supera el largo permitido.";
                }

                if (isset($regla['enum']) && ! in_array($valor, (array) $regla['enum'], true)) {
                    $errores[] = "La propiedad '{$nombre}' no pertenece al enum permitido.";
                }
            }
        }

        return $errores;
    }

    /**
     * @param  list<string>  $tipos
     */
    private function cumpleTipo(mixed $valor, array $tipos): bool
    {
        foreach ($tipos as $tipo) {
            $cumple = match ($tipo) {
                'string' => is_string($valor),
                'integer' => is_int($valor),
                'number' => is_int($valor) || is_float($valor),
                'boolean' => is_bool($valor),
                'array' => is_array($valor) && array_is_list($valor),
                'object' => is_array($valor),
                'null' => $valor === null,
                default => true,
            };

            if ($cumple) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    private function esquema(): array
    {
        if ($this->esquemaCache !== null) {
            return $this->esquemaCache;
        }

        $ruta = resource_path(self::RUTA_ESQUEMA);
        $contenido = file_get_contents($ruta);

        if ($contenido === false) {
            throw new \RuntimeException('No se pudo leer el esquema de reconciliacion.');
        }

        /** @var array<string, mixed> $esquema */
        $esquema = json_decode($contenido, true, 512, JSON_THROW_ON_ERROR);
        $this->esquemaCache = $esquema;

        return $esquema;
    }
}
