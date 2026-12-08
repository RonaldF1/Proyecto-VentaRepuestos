#!/usr/bin/env bash
set -e

cd /var/www/html

# Render/hosts inject runtime env vars; ensure Laravel has an APP_KEY.
if [ -z "${APP_KEY:-}" ]; then
  echo "[motor] APP_KEY no esta definido. Generando uno temporal para este contenedor..."
  export APP_KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')"
fi

# Render asigna PORT dinamicamente.
if [ -n "${PORT:-}" ]; then
  echo "[motor] Configurando Apache para escuchar en puerto ${PORT}..."
  sed -ri "s/Listen 80/Listen ${PORT}/" /etc/apache2/ports.conf || true
  sed -ri "s/:80>/:${PORT}>/" /etc/apache2/sites-available/000-default.conf || true
fi

# Evita fallos de login/panel cuando SESSION_DRIVER=database y faltan tablas.
if [ "${SESSION_DRIVER:-}" = "database" ]; then
  if [ ! -f database/migrations/*create_sessions_table*.php ] && [ ! -f database/migrations/*create_sessions_table*.php ]; then
    echo "[motor] Advertencia: SESSION_DRIVER=database sin migracion de sessions."
  fi
fi

# Cache config/routes/views when running in production.
if [ "${APP_ENV:-production}" = "production" ]; then
  php artisan config:clear || true
  php artisan config:cache || true
  php artisan route:cache || true
  php artisan view:cache || true
fi

# Optional migrations/seed at boot (disabled by default).
if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
  echo "[motor] Ejecutando migraciones..."
  php artisan migrate --force
fi

if [ "${RUN_SEED:-false}" = "true" ]; then
  echo "[motor] Ejecutando seeders..."
  php artisan db:seed --force
fi

exec "$@"
