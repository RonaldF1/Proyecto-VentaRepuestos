# Evidencia del sistema heredado (SOAP)

Fecha de la corrida: **2026-12-03**
Responsable: persona A (SOAP + reconciliación).

Esta carpeta guarda la salida real de las comprobaciones hechas en el entorno
local. Los archivos se pueden regenerar con los comandos de cada sección.

## 1. Entorno

| Dato | Valor |
|---|---|
| PHP CLI | 8.5.11 NTS (el PI pide 8.3; el hosting debe usar 8.3+) |
| `ext-soap` | OK (`extension=soap` habilitada en `php.ini`) |
| WSDL | `document/literal`, target namespace `urn:rdc:heredado:inventario` |
| Endpoint local | `http://127.0.0.1:8081/index.php` |

Salida (`php-soap.txt`):

```text
soap=OK
version=8.5.11
ini=C:\php\php-8.5.11-nts-Win32-vs17-x64\php.ini
```

## 2. WSDL publicado con `?wsdl`

Comando:

```powershell
Invoke-WebRequest 'http://127.0.0.1:8081/index.php?wsdl' -UseBasicParsing
```

Resultado: **HTTP 200**, `Content-Type: text/xml; charset=utf-8`, 2711 bytes.
El WSDL completo quedó en `wsdl.xml` e incluye:

```xml
<operation name="ListarInventario">
<soap:address location="http://127.0.0.1:8081/index.php"/>
```

La ubicación se genera con la URL real de la petición (`%BASE_URL%`), por lo que
el mismo archivo sirve detrás de HTTPS sin cambios.

## 3. Operación `ListarInventario` con `SoapClient`

Comando:

```powershell
php heredado/cliente-soap.php 'http://127.0.0.1:8081/index.php?wsdl'
```

Salida completa en `listar-inventario.txt`; empieza así:

```text
OK articulos=15
CONTRATO-001 | CAFE TARRAZU GRANO 250G | CAF-GR | 37 | BOD-CENTRAL
CAF-TAR | CAFE TARRAZU MOLIDO | CAF-MOL | 18 | BOD-CENTRAL
CAF-BRU-500 | CAFE BRUNCA GRANO 500G | CAF-GR | 11 | BOD-CENTRAL
```

El cliente parseó el WSDL, invocó la operación y recibió los 15 artículos, cada
uno con `codigo`, `descripcion`, `categoria`, `existencias` y `bodega`.

## 4. SOAP Fault ante un error interno

El servicio admite el hook `HEREDADO_FORZAR_FALLO=1` para demostrar que un error
interno responde con `soap:Fault` y no con una página de error.

```powershell
$env:HEREDADO_FORZAR_FALLO='1'
php -S 127.0.0.1:8082 -t public public/index.php
php heredado/cliente-soap.php 'http://127.0.0.1:8082/index.php?wsdl'
```

Salida (`soap-fault.txt`):

```text
SOAP Fault
faultcode=soap:Server
faultstring=Error interno del inventario heredado.
```

Cuerpo HTTP crudo:

```http
HTTP/1.1 500 Internal Server Error
Content-Type: text/xml; charset=utf-8
```

```xml
<?xml version="1.0" encoding="UTF-8"?>
<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/">
  <soap:Body>
    <soap:Fault>
      <faultcode>soap:Server</faultcode>
      <faultstring>Error interno del inventario heredado.</faultstring>
    </soap:Fault>
  </soap:Body>
</soap:Envelope>
```

El motor captura ese Fault en `SoapInventarioAdapter`, lo registra en la bitácora
con `sistema=heredado`, `estado=fallo` y `codigo_http=500`, y no interrumpe la
reconciliación. La prueba automatizada de ese comportamiento es
`motor/tests/Feature/Reconciliacion/SoapFaultTest.php`.

## 5. Pruebas automatizadas de la persona A

```powershell
cd motor
php artisan test tests/Feature/Reconciliacion --compact
```

Resultado: **14 passed (90 assertions)**.

| Prueba | Archivo |
|---|---|
| 4.6.1.a SOAP Fault no interrumpe y queda en bitácora | `SoapFaultTest.php` |
| 4.6.1.b código = SKU sin llamar a la IA | `EmparejamientoSkuTest.php` |
| 4.6.1.c confianza < 0,85 queda pendiente | `UmbralConfianzaTest.php` |
| 4.6.1.d salida fuera de esquema se descarta | `EsquemaInvalidoTest.php` |
| Revertir restaura existencias y vuelve a pendiente | `ReversionTest.php` |
| 4.3.6 espera `Retry-After` y reintenta una vez (IA y tienda) | `ReintentoRetryAfterTest.php` |

Las pruebas no necesitan internet ni la extensión `soap`: usan los dobles
`motor/tests/Support/Reconciliacion/*`. El SOAP real se demuestra en las
secciones 2 a 4.

## 5.1 Integración real SOAP → motor

Además de las pruebas aisladas, se ejecutó una reconciliación completa contra el
servicio SOAP real (sin doble del heredado), con IA y tienda simuladas para no
depender de claves externas. Resultado en `integracion-soap.txt`:

```text
articulos=15, por_sku=9, propuestas_ia=6, aplicadas=8, pendientes=7, errores=0
bitacora heredado: estado=exito, codigo_http=200
```

Esto confirma que `SoapInventarioAdapter` normaliza la respuesta real del WSDL y
que el flujo de reconciliación completo llega hasta la cola de revisión.

## 6. Despliegue con HTTPS

El servicio está desplegado en Render:

```text
https://proyecto-ventarepuestos.onrender.com/index.php
```

La evidencia capturada contra esa URL está en `publica/`:

- WSDL público con `soap:address` en HTTPS (`publica/wsdl.xml`).
- `ListarInventario` con los 15 artículos (`publica/listar-inventario.txt`).
- SOAP Fault público con HTTP 500 (`publica/soap-fault.txt`).
- Reconciliación del motor contra la URL pública
  (`publica/reconciliacion-publica.txt`).

Ver `publica/README.md` para el detalle del despliegue (Dockerfile, PHP 8.3.37,
`ext-soap`, Root Directory `heredado/`) y `heredado/DESPLIEGUE.md` para la guía
de Apache/Nginx y Render.
