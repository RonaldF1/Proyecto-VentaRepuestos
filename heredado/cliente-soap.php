<?php

declare(strict_types=1);

/**
 * Cliente de evidencia del sistema heredado.
 *
 * Uso:
 *   php heredado/cliente-soap.php [url-del-wsdl]
 *
 * Por defecto usa http://127.0.0.1:8081/index.php?wsdl.
 * Sale con codigo 0 si lista el inventario y con codigo 1 si recibe un Fault.
 */

$url = $argv[1] ?? 'http://127.0.0.1:8081/index.php?wsdl';

try {
    $cliente = new SoapClient($url, [
        'cache_wsdl' => WSDL_CACHE_NONE,
        'exceptions' => true,
        'connection_timeout' => 10,
    ]);

    $respuesta = $cliente->ListarInventario();
    $articulos = is_array($respuesta->articulo) ? $respuesta->articulo : [$respuesta->articulo];

    echo 'OK articulos='.count($articulos).PHP_EOL;

    foreach ($articulos as $articulo) {
        echo implode(' | ', [
            (string) $articulo->codigo,
            (string) $articulo->descripcion,
            (string) $articulo->categoria,
            (string) $articulo->existencias,
            (string) $articulo->bodega,
        ]).PHP_EOL;
    }

    exit(0);
} catch (SoapFault $e) {
    fwrite(STDERR, 'SOAP Fault'.PHP_EOL);
    fwrite(STDERR, 'faultcode='.$e->faultcode.PHP_EOL);
    fwrite(STDERR, 'faultstring='.$e->faultstring.PHP_EOL);

    exit(1);
} catch (Throwable $e) {
    fwrite(STDERR, 'ERROR '.get_class($e).': '.$e->getMessage().PHP_EOL);

    exit(1);
}
