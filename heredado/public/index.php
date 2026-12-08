<?php

declare(strict_types=1);

/**
 * Punto de entrada del sistema heredado (SOAP document/literal).
 *
 * Uso local:
 *   php -S 127.0.0.1:8081 -t public public/index.php
 *
 * Endpoint:  http://127.0.0.1:8081/index.php
 * WSDL:      http://127.0.0.1:8081/index.php?wsdl
 *
 * Requiere la extension soap de PHP habilitada.
 */

require __DIR__.'/../src/Inventario.php';

$rutaInventario = getenv('HEREDADO_INVENTARIO') ?: __DIR__.'/../inventario.json';
$rutaWsdl = __DIR__.'/../inventario.wsdl';

$esHttps = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
$host = $_SERVER['HTTP_HOST'] ?? '127.0.0.1:8081';
$hostPermitido = getenv('HEREDADO_PUBLIC_HOST') ?: $host;
if (! preg_match('/^[a-zA-Z0-9.\-:]+$/', $hostPermitido) || str_contains($hostPermitido, '..')) {
    $hostPermitido = '127.0.0.1:8081';
}
$ruta = strtok($_SERVER['REQUEST_URI'] ?? '/index.php', '?') ?: '/index.php';
$baseUrl = ($esHttps ? 'https' : 'http').'://'.$hostPermitido.$ruta;

$wsdl = file_get_contents($rutaWsdl);

if ($wsdl === false) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'WSDL no disponible.';
    exit;
}

$wsdl = str_replace('%BASE_URL%', htmlspecialchars($baseUrl, ENT_QUOTES | ENT_XML1), $wsdl);

// Solicitud del WSDL: se publica con la URL real de este despliegue.
if (array_key_exists('wsdl', $_GET)) {
    header('Content-Type: text/xml; charset=utf-8');
    echo $wsdl;
    exit;
}

// SoapServer necesita un WSDL con la ubicacion real; se usa una copia temporal.
$wsdlTemporal = tempnam(sys_get_temp_dir(), 'heredado-wsdl-');

if ($wsdlTemporal === false) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No se pudo preparar el WSDL.';
    exit;
}

file_put_contents($wsdlTemporal, $wsdl);

try {
    $servidor = new SoapServer($wsdlTemporal, [
        'cache_wsdl' => WSDL_CACHE_NONE,
        'encoding' => 'UTF-8',
        'exceptions' => true,
    ]);

    $servidor->setObject(new Inventario($rutaInventario));
    $servidor->handle();
} catch (Throwable $e) {
    error_log('[heredado] '.$e->getMessage());

    if (! headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/xml; charset=utf-8');
        echo '<?xml version="1.0" encoding="UTF-8"?>'
            .'<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/">'
            .'<soap:Body><soap:Fault>'
            .'<faultcode>soap:Server</faultcode>'
            .'<faultstring>Error interno del inventario heredado.</faultstring>'
            .'</soap:Fault></soap:Body></soap:Envelope>';
    }
} finally {
    @unlink($wsdlTemporal);
}
