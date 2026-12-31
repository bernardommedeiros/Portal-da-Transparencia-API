# Imagem para desenvolvimento local.
FROM php:8.3-cli

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev libpng-dev libjpeg62-turbo-dev unzip \
    && docker-php-ext-configure gd --with-jpeg \
    && docker-php-ext-install pdo_pgsql gd exif \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/php.ini /usr/local/etc/php/conf.d/portal.ini

WORKDIR /app
COPY . .
RUN composer install --no-interaction --prefer-dist

EXPOSE 8000
CMD ["sh", "docker/start.sh"]
