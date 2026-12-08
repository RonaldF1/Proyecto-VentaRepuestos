# Evidencia del servicio heredado desplegado con HTTPS

Fecha de la corrida: **2026-12-04**
Responsable: persona A (SOAP + reconciliación).
URL pública: **https://proyecto-ventarepuestos.onrender.com**

Esta carpeta contiene la misma evidencia de `heredado/evidencia/`, pero capturada
contra el servicio real desplegado en Render, no contra `127.0.0.1`.

## 1. Despliegue

| Dato | Valor |
|---|---|
| Plataforma | Render (Web Service, Docker) |
| Repositorio | `RonaldF1/Proyecto-VentaRepuestos` |
| Commit desplegado | `4cac38bd` (`chore(heredado): agregar Dockerfile para despliegue en Render`) |
| Imagen | `php:8.3-apache` + `docker-php-ext-install soap` |
| PHP del contenedor | 8.3.37 |
| `ext-soap` | OK |
| Document root | `/var/www/html/public` (carpeta `heredado/` como Root Directory) |
| TLS | Render termina HTTPS y reenvía `X-Forwarded-Proto: https` |
| Puerto | 80 (Render lo publica como HTTPS) |

El `Dockerfile` instala `libxml2-dev`, compila `ext-soap`, habilita
`mod_rewrite` y configura Apache para que `public/` sea la raíz. Render asigna el
certificado HTTPS automáticamente.

## 2. WSDL público (`?wsdl`)

Comando:

```powershell
Invoke-WebRequest 'https://proyecto-ventarepuestos.onrender.com/index.php?wsdl' -UseBasicParsing
```

Resultado (`wsdl-http.txt`):

```text
url=https://proyecto-ventarepuestos.onrender.com/index.php?wsdl
status=200
content-type=text/xml; charset=utf-8
bytes=2734
soap-address=https://proyecto-ventarepuestos.onrender.com/index.php
```

El WSDL completo quedó en `wsdl.xml`. La ubicación del servicio se genera con la
petición real, por lo que quedó en **HTTPS** y no hubo que editar el archivo:

```xml
<soap:address location="https://proyecto-ventarepuestos.onrender.com/index.php"/>
```

## 3. Operación `ListarInventario` con `SoapClient`

Comando:

```powershell
php heredado/cliente-soap.php 'https://proyecto-ventarepuestos.onrender.com/index.php?wsdl'
```

Salida completa en `listar-inventario.txt`; empieza así:

```text
OK articulos=15
CONTRATO-001 | CAFE TARRAZU GRANO 250G | CAF-GR | 37 | BOD-CENTRAL
CAF-TAR | CAFE TARRAZU MOLIDO | CAF-MOL | 18 | BOD-CENTRAL
CAF-BRU-500 | CAFE BRUNCA GRANO 500G | CAF-GR | 11 | BOD-CENTRAL
CAF-ORO-250 | CAFE OROSI MOLIDO 250G | CAF-MOL | 26 | BOD-CENTRAL
CAF-TUR-250 | CAFE TURRIALBA GRANO 250G | CAF-GR | 6 | BOD-CENTRAL
```

`SoapClient` descargó el WSDL por HTTPS, invocó la operación y recibió los 15
artículos con `codigo`, `descripcion`, `categoria`, `existencias` y `bodega`.

También se probó el mismo endpoint con un POST SOAP crudo, igual al que se usa en
Postman (`listar-inventario-http.txt` y `listar-inventario-http.xml`):

```text
url=https://proyecto-ventarepuestos.onrender.com/index.php
metodo=POST
content-type=text/xml; charset=utf-8
status=200
articulos=15
```

## 4. SOAP Fault público

Se envió una operación inexistente (`OperacionInexistente`) por HTTP POST. El
`SoapServer` respondió con un Fault real, no con una página de error de PHP.

Comando:

```powershell
$body = '<?xml version="1.0"?><soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body><OperacionInexistente xmlns="urn:rdc:heredado:inventario"/></soap:Body></soap:Envelope>'
Invoke-WebRequest 'https://proyecto-ventarepuestos.onrender.com/index.php' -Method Post -ContentType 'text/xml; charset=utf-8' -Body $body
```

Salida (`soap-fault.txt`):

```text
HTTP 500

<?xml version="1.0" encoding="UTF-8"?>
<SOAP-ENV:Envelope xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/">
  <SOAP-ENV:Body>
    <SOAP-ENV:Fault>
      <faultcode>SOAP-ENV:Server</faultcode>
      <faultstring>Procedure 'OperacionInexistente' not present</faultstring>
    </SOAP-ENV:Fault>
  </SOAP-ENV:Body>
</SOAP-ENV:Envelope>
```

El Fault por error interno (`faultcode=soap:Server`,
`faultstring=Error interno del inventario heredado.`) se demostró en local con
`HEREDADO_FORZAR_FALLO=1` y está documentado en `../README.md` y `../soap-fault.txt`.

## 5. Reconciliación del motor contra el servicio público

Se ejecutó `ReconciliadorService` con el `SoapInventarioAdapter` real apuntando a
la URL pública. La IA y la tienda se simularon para no depender de credenciales
externas; el objetivo de esta corrida es demostrar el consumo del SOAP público.

Configuración:

```dotenv
HEREDADO_WSDL_URL=https://proyecto-ventarepuestos.onrender.com/index.php
HEREDADO_TIMEOUT=60
```

Resultado (`reconciliacion-publica.txt`):

```json
{
    "url": "https://proyecto-ventarepuestos.onrender.com/index.php",
    "duracion_segundos": 1.4,
    "resumen": {
        "ejecutada": true,
        "articulos": 15,
        "por_sku": 9,
        "propuestas_ia": 6,
        "aplicadas": 9,
        "pendientes": 6,
        "descartadas": 0,
        "errores": 0
    },
    "ia_llamadas": 6,
    "actualizaciones_tienda": 9,
    "bitacora_heredado": {
        "estado": "exito",
        "codigo_http": 200,
        "intentos": 1,
        "error": null
    },
    "reconciliaciones": 15,
    "pendientes": 6
}
```

Esto confirma que el motor leyó el WSDL por HTTPS, recibió los 15 artículos y
registró la llamada en la bitácora como `heredado / exito / 200`.

## 6. Validación externa en SoapUI o Postman

Pendiente de captura. El WSDL público a importar es:

```text
https://proyecto-ventarepuestos.onrender.com/index.php?wsdl
```

**SoapUI:** `File > New SOAP Project` → pegar la URL → dejar “Create Requests” →
ejecutar `ListarInventario` con el botón verde. Debe responder 200 con 15
`<articulo>`. Guardar captura en esta carpeta como `soapui-listar-inventario.png`.

**Postman:** `Import` → pegar la URL del WSDL (o crear un POST a
`https://proyecto-ventarepuestos.onrender.com/index.php` con
`Content-Type: text/xml` y el sobre SOAP de la sección 4). Guardar captura como
`postman-listar-inventario.png`.

## 7. Archivos de esta carpeta

| Archivo | Contenido |
|---|---|
| `wsdl.xml` | WSDL público completo (2734 bytes) |
| `wsdl-http.txt` | Código HTTP, content-type y `soap:address` HTTPS |
| `listar-inventario.txt` | Salida de `SoapClient` con los 15 artículos |
| `listar-inventario-http.txt` | POST SOAP crudo: HTTP 200 y 15 artículos |
| `listar-inventario-http.xml` | Respuesta XML cruda del POST SOAP |
| `soap-fault.txt` | Fault público (HTTP 500 + `SOAP-ENV:Fault`) |
| `reconciliacion-publica.txt` | Reconciliación del motor contra la URL pública |
| `render-deploy.txt` | Log de despliegue de Render (PHP 8.3.37, puerto 80) |
| `README.md` | Este informe |

## 8. Notas operativas

- El plan gratuito de Render **suspende la instancia por inactividad**. La primera
  petición después de un rato puede tardar decenas de segundos; por eso la
  evidencia se capturó con `HEREDADO_TIMEOUT=60`. En el motor conviene usar 60 o
  mantener el servicio despierto con un monitor (por ejemplo, un cron externo).
- `HEREDADO_FORZAR_FALLO` no está activo en el servicio público. Solo se usó en
  local para el Fault de error interno.
- No se subieron credenciales ni `.env`; el servicio heredado no los necesita.
