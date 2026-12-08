# Despliegue del sistema heredado con HTTPS

El servicio es PHP puro con `SoapServer`; no necesita Composer, base de datos ni
framework. Solo requiere PHP 8.3 o superior con `ext-soap` y un servidor web con
HTTPS.

## 1. Requisitos del hosting

- PHP 8.3+ con `extension=soap` habilitada.
- Apache con `mod_rewrite` (el `.htaccess` ya viene incluido) o Nginx con una
  regla equivalente.
- Certificado TLS válido (Let's Encrypt, cPanel AutoSSL, Cloudflare, etc.).
- El documento raíz del sitio debe apuntar a la carpeta `public/`.

Verificar en el servidor:

```bash
php -r "echo PHP_VERSION, ' ', extension_loaded('soap') ? 'SOAP OK' : 'SOAP MISSING', PHP_EOL;"
```

## 2. Subir los archivos

Subir el contenido de `heredado/` fuera de la carpeta pública del hosting y
configurar el dominio o subdominio para que sirva `heredado/public/`.

Estructura mínima en el servidor:

```
heredado/
├── public/index.php      <- documento raíz
├── public/.htaccess
├── src/Inventario.php
├── inventario.json
└── inventario.wsdl
```

No subir `cliente-soap.php` ni este README dentro de `public/`.

### Render (opción usada)

El servicio está desplegado en Render usando el `Dockerfile` incluido:

```text
https://proyecto-ventarepuestos.onrender.com/index.php
https://proyecto-ventarepuestos.onrender.com/index.php?wsdl
```

Configuración del Web Service:

| Campo | Valor |
|---|---|
| Repository | `RonaldF1/Proyecto-VentaRepuestos` |
| Root Directory | `heredado` |
| Runtime | Docker |
| Dockerfile Path | `Dockerfile` (relativo a `heredado/`) |
| Port | `80` (Render lo detecta y publica por HTTPS) |
| Health Check Path | `/index.php?wsdl` (opcional) |
| Environment | ninguna obligatoria |

El `Dockerfile` parte de `php:8.3-apache`, compila `ext-soap`, habilita
`mod_rewrite` y cambia el document root de Apache a `/var/www/html/public`.
Render asigna el certificado HTTPS y reenvía `X-Forwarded-Proto: https`; por eso
el `soap:address` del WSDL sale en `https://` sin tocar el código.

> El plan gratuito suspende la instancia por inactividad. La primera petición
> puede tardar decenas de segundos: usar `HEREDADO_TIMEOUT=60` en el motor o
> mantener el servicio despierto con un monitor externo.

### Apache (VirtualHost)

```apache
<VirtualHost *:443>
    ServerName heredado.example.com
    DocumentRoot /var/www/heredado/public

    SSLEngine on
    SSLCertificateFile      /etc/letsencrypt/live/heredado.example.com/fullchain.pem
    SSLCertificateKeyFile   /etc/letsencrypt/live/heredado.example.com/privkey.pem

    <Directory /var/www/heredado/public>
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

### Nginx

```nginx
server {
    listen 443 ssl;
    server_name heredado.example.com;
    root /var/www/heredado/public;
    index index.php;

    ssl_certificate     /etc/letsencrypt/live/heredado.example.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/heredado.example.com/privkey.pem;

    location / {
        try_files $uri /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }
}
```

## 3. Verificar el WSDL y la operación

```bash
curl -fsS "https://heredado.example.com/index.php?wsdl" | head -n 5
php heredado/cliente-soap.php "https://heredado.example.com/index.php?wsdl"
```

Debe responder `OK articulos=15` y una línea por artículo.

## 4. Conectar el motor

En el `.env` del motor:

```dotenv
HEREDADO_WSDL_URL=https://proyecto-ventarepuestos.onrender.com/index.php
HEREDADO_TIMEOUT=60
```

Luego:

```bash
php artisan config:clear
php artisan heredado:reconciliar
```

El WSDL reemplaza `%BASE_URL%` por la URL real de la petición, así que el mismo
código funciona en HTTP local y en HTTPS detrás de un proxy. Si el proxy termina
TLS, asegurarse de reenviar `X-Forwarded-Proto: https`; el `index.php` también
detecta `HTTPS=on`. Si el WSDL se publica con `http://`, ajustar la variable de
entorno del proxy o el `fastcgi_param HTTPS on;`.

## 5. Evidencia de despliegue

La evidencia de la URL pública está en `heredado/evidencia/publica/`:

1. `wsdl.xml` y `wsdl-http.txt`: WSDL por HTTPS con `soap:address` HTTPS.
2. `listar-inventario.txt`: `cliente-soap.php` con los 15 artículos.
3. `soap-fault.txt`: Fault público (HTTP 500 + `SOAP-ENV:Fault`).
4. `reconciliacion-publica.txt`: reconciliación del motor contra la URL pública.
5. `README.md`: informe del despliegue en Render.

Para el Fault por error interno, en local o en un entorno de staging:

```powershell
$env:HEREDADO_FORZAR_FALLO='1'
php heredado/cliente-soap.php 'https://<host>/index.php?wsdl'
```

Desactivar la variable inmediatamente después de capturar la evidencia.

## Estado actual del despliegue

El servicio está desplegado y verificado en Render:

- WSDL: <https://proyecto-ventarepuestos.onrender.com/index.php?wsdl>
- Operación: <https://proyecto-ventarepuestos.onrender.com/index.php>
- Commit: `4cac38bd`
- PHP: 8.3.37 con `ext-soap`

Pendiente: importar el WSDL público en SoapUI o Postman y guardar la captura en
`heredado/evidencia/publica/`.
