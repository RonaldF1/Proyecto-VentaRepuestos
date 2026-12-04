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
HEREDADO_WSDL_URL=https://heredado.example.com/index.php
HEREDADO_TIMEOUT=10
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

Guardar en `heredado/evidencia/`:

1. Salida de `curl` del WSDL (cabecera y `soap:address`).
2. Salida de `cliente-soap.php` con los 15 artículos.
3. Salida de `cliente-soap.php` contra un servicio con `HEREDADO_FORZAR_FALLO=1`
   mostrando `faultcode=soap:Server` y `faultstring`.
4. Una ejecución de `php artisan heredado:reconciliar` con `HEREDADO_WSDL_URL`
   apuntando a la URL pública.

## Pendiente de infraestructura

Para completar el despliegue real hace falta acceso al hosting o dominio del
equipo. En este repositorio no hay credenciales ni configuración de servidor, por
lo que la guía anterior es el paso a ejecutar por quien tenga ese acceso.
