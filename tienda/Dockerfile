FROM wordpress:6.7-php8.3-apache

# Extensiones y ajustes comunes para WooCommerce/WordPress detrás de HTTPS.
RUN apt-get update \
 && apt-get install -y --no-install-recommends \
    unzip \
    libzip-dev \
    libxml2-dev \
    libicu-dev \
    libpng-dev \
    libjpeg62-turbo-dev \
    libfreetype6-dev \
 && docker-php-ext-configure gd --with-freetype --with-jpeg \
 && docker-php-ext-configure intl \
 && docker-php-ext-install -j"$(nproc)" \
    gd \
    zip \
    intl \
    soap \
    mysqli \
    pdo_mysql \
    bcmath \
    opcache \
 && rm -rf /var/lib/apt/lists/* \
 && a2enmod rewrite headers \
 && printf '%s\n' 'SetEnvIf X-Forwarded-Proto "^https$" HTTPS=on' > /etc/apache2/conf-available/https-proxy.conf \
 && a2enconf https-proxy

COPY uploads.ini /usr/local/etc/php/conf.d/uploads.ini

# Nota: esta imagen levanta un WordPress limpio.
# Para publicar la tienda real de este proyecto debes migrar BD + wp-content
# (plugins, temas, uploads) desde el entorno local (LocalWP).
EXPOSE 80
CMD ["apache2-foreground"]
