# Despliegue de tienda (WooCommerce)

Este directorio contiene una plantilla de despliegue Docker para WordPress/WooCommerce.

## Importante

La tienda real del proyecto **no está completa en este repo** (solo hay `.gitkeep` en `plugins/` y `themes/`).  
Por eso este Dockerfile levanta un **WordPress limpio**. Para publicar la tienda real debes migrar:

- Base de datos MySQL/MariaDB (export desde LocalWP).
- `wp-content/plugins` (incluye WooCommerce y plugins del proyecto).
- `wp-content/themes`.
- `wp-content/uploads`.

## Uso local (prueba)

```bash
docker compose up --build
```

Abrir: `http://localhost:8080`

## Publicación (producción)

1. Crear base de datos MariaDB/MySQL administrada.
2. Desplegar este contenedor en un host con HTTPS (Render/Railway/Fly/VPS).
3. Configurar variables:
   - `WORDPRESS_DB_HOST`
   - `WORDPRESS_DB_NAME`
   - `WORDPRESS_DB_USER`
   - `WORDPRESS_DB_PASSWORD`
   - `WP_HOME=https://tu-tienda.example.com`
   - `WP_SITEURL=https://tu-tienda.example.com`
4. Importar la BD y copiar `wp-content` de la tienda real.
5. En WP Admin, verificar WooCommerce, enlaces permanentes y HTTPS.

## Credenciales

No guardar credenciales en el repositorio. Entregarlas solo por el canal indicado por el curso.
