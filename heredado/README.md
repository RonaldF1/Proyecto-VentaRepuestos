# Sistema heredado (SOAP)

Servicio SOAP independiente del motor, escrito en PHP con `SoapServer`.
Representa el inventario viejo del negocio y solo expone una operación:
`ListarInventario`, sin parámetros.

## Requisitos

- PHP 8.3 o superior con la extensión `soap` habilitada (`extension=soap`).
- No requiere Composer ni base de datos: el inventario vive en `inventario.json`.

En el equipo de desarrollo ya está habilitada (`extension=soap` en el `php.ini`
de la CLI). Verificar con:

```powershell
php -r "echo extension_loaded('soap') ? 'SOAP OK' : 'SOAP MISSING';"
```

Si falta, habilitar `extension=soap` en el `php.ini` de la CLI o usar el PHP del
hosting. Los tests de reconciliación no dependen de la extensión porque usan el
puerto `InventarioHeredadoPort` simulado.

## Ejecutar en local

```powershell
cd heredado
php -S 127.0.0.1:8081 -t public public/index.php
```

- Endpoint: <http://127.0.0.1:8081/index.php>
- WSDL: <http://127.0.0.1:8081/index.php?wsdl>

El WSDL reemplaza `%BASE_URL%` por la URL real de la petición, por lo que sirve
igual en local y detrás de HTTPS.

## Inventario

15 artículos con la composición que exige el Proyecto Integrador:

| Tipo | Cantidad | Códigos |
|---|---:|---|
| Mismo SKU de la tienda | 9 | `CONTRATO-001`, `CAF-TAR`, `CAF-BRU-500`, `CAF-ORO-250`, `CAF-TUR-250`, `CAF-GUA-1K`, `CAF-VCE-250`, `CAF-VOC-500`, `CAF-TRI-250` |
| Producto de la tienda, código distinto | 4 | `CER-TAZA-01` → `TAZ-CER-01`, `PREN-FRA-600` → `PRE-FRA-01`, `MOL-MANUAL` → `MOL-MAN-01`, `FILTRO-P100` → `FIL-PAP-100` |
| Sin producto en la tienda | 2 | `REP-ACE-5W30`, `TER-INFR-01` |

Las descripciones están abreviadas en mayúsculas y las categorías usan códigos
propios del sistema viejo, a propósito.

## Cliente de evidencia

```powershell
php heredado/cliente-soap.php 'http://127.0.0.1:8081/index.php?wsdl'
```

Imprime `OK articulos=15` y una línea por artículo. Si recibe un Fault, sale con
código 1 y muestra `faultcode`/`faultstring`.

Para demostrar el SOAP Fault, arrancar el servicio con el hook de pruebas:

```powershell
$env:HEREDADO_FORZAR_FALLO='1'
php -S 127.0.0.1:8082 -t public public/index.php
php heredado/cliente-soap.php 'http://127.0.0.1:8082/index.php?wsdl'
```

El servicio responde `HTTP 500` con un `soap:Fault` (`faultcode=soap:Server`), no
con una página de error. La evidencia capturada está en `heredado/evidencia/`.

## Despliegue

Ver `heredado/DESPLIEGUE.md` para los pasos de Apache/Nginx, HTTPS y conexión del
motor. Subir la carpeta `heredado/` a un hosting con PHP y HTTPS. El documento
raíz debe apuntar a `public/`. Verificar desde internet:

```powershell
curl "https://<host>/index.php?wsdl"
```

Probar la operación con `SoapClient` (desde el motor o un script aparte):

```php
$cliente = new SoapClient('https://<host>/index.php?wsdl', ['cache_wsdl' => WSDL_CACHE_NONE]);
$respuesta = $cliente->ListarInventario();
```

## Pendientes (dueño: persona A)

- [x] Verificar que el WSDL valide en un cliente externo (`SoapClient`).
- [x] Probar un SOAP Fault forzando un error interno.
- [x] Documentar la evidencia en `heredado/evidencia/`.
- [ ] Configurar `HEREDADO_WSDL_URL` del motor con la URL pública (requiere
      acceso al hosting).
- [ ] Repetir la evidencia contra la URL HTTPS desplegada.
