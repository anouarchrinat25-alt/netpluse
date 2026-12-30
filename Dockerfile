FROM php:8.3-apache

RUN apt-get update && apt-get install -y \
    iputils-ping snmp libsnmp-dev libzip-dev libsqlite3-dev unzip git \
    && docker-php-ext-install pdo pdo_mysql pdo_sqlite snmp zip \
    && chmod u+s /bin/ping \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf

COPY --from=composer:latest /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
COPY . .

RUN composer install --no-dev --optimize-autoloader \
    && mkdir -p database storage/framework/{sessions,views,cache} bootstrap/cache \
    && touch database/database.sqlite \
    && chown -R www-data:www-data /var/www/html

EXPOSE 80
CMD php artisan migrate --force && apache2-foreground
