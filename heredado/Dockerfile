FROM php:8.3-apache

RUN apt-get update \
 && apt-get install -y --no-install-recommends libxml2-dev \
 && docker-php-ext-install soap \
 && rm -rf /var/lib/apt/lists/* \
 && a2enmod rewrite \
 && printf '%s\n' 'SetEnvIf X-Forwarded-Proto "^https$" HTTPS=on' \
      > /etc/apache2/conf-available/https-proxy.conf \
 && a2enconf https-proxy

COPY . /var/www/html/
RUN sed -ri -e 's!/var/www/html!/var/www/html/public!g' \
      /etc/apache2/sites-available/*.conf \
      /etc/apache2/apache2.conf \
      /etc/apache2/conf-available/*.conf

EXPOSE 80