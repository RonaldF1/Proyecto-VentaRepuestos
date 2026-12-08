FROM composer:2 AS vendor

WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-interaction \
    --prefer-dist \
    --no-scripts \
    --ignore-platform-reqs

FROM php:8.4-apache

RUN apt-get update \
 && apt-get install -y --no-install-recommends \
    libpq-dev \
    libzip-dev \
    libxml2-dev \
    libicu-dev \
    unzip \
    git \
 && docker-php-ext-configure intl \
 && docker-php-ext-install -j"$(nproc)" \
    pdo_pgsql \
    pgsql \
    zip \
    intl \
    bcmath \
    opcache \
    soap \
 && rm -rf /var/lib/apt/lists/* \
 && a2enmod rewrite headers \
 && printf '%s\n' 'SetEnvIf X-Forwarded-Proto "^https$" HTTPS=on' \
      > /etc/apache2/conf-available/https-proxy.conf \
 && a2enconf https-proxy

WORKDIR /var/www/html

COPY --from=vendor /app/vendor ./vendor
COPY . .

RUN cp .env.example .env \
 && php artisan package:discover --ansi \
 && rm -f .env \
 && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
 && chown -R www-data:www-data storage bootstrap/cache \
 && chmod -R ug+rw storage bootstrap/cache

COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN sed -i 's/\r$//' /usr/local/bin/docker-entrypoint.sh \
 && chmod +x /usr/local/bin/docker-entrypoint.sh

RUN sed -ri -e 's!/var/www/html!/var/www/html/public!g' \
      /etc/apache2/sites-available/*.conf \
      /etc/apache2/apache2.conf \
      /etc/apache2/conf-available/*.conf \
 && printf '%s\n' \
      '<Directory /var/www/html/public>' \
      '    AllowOverride All' \
      '    Require all granted' \
      '</Directory>' \
      > /etc/apache2/conf-available/laravel.conf \
 && a2enconf laravel

EXPOSE 80

ENTRYPOINT ["docker-entrypoint.sh"]
CMD ["apache2-foreground"]
