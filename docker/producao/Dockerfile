# Imagem de produção. Construa a partir da raiz do repositório:
#   docker build -f docker/producao/Dockerfile -t portal-api .

# Esta base já traz FrankenPHP, Composer e o driver do PostgreSQL, e roda sem root.
FROM serversideup/php:8.3-frankenphp AS dependencias
USER root
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist
COPY . .
RUN composer dump-autoload --no-dev --optimize

FROM serversideup/php:8.3-frankenphp
ENV APP_NAME="Portal da Transparência API" \
    APP_ENV=production \
    APP_DEBUG=false \
    APP_LOCALE=pt_BR \
    LOG_CHANNEL=stderr \
    LOG_LEVEL=info \
    DB_CONNECTION=pgsql \
    CACHE_STORE=database \
    SESSION_DRIVER=array \
    PORT=8080 \
    PHP_OPCACHE_ENABLE=1 \
    PHP_OPCACHE_MEMORY_CONSUMPTION=128 \
    PHP_MEMORY_LIMIT=128M \
    PHP_UPLOAD_MAX_FILE_SIZE=6M \
    PHP_POST_MAX_SIZE=8M \
    PHP_DISPLAY_ERRORS=0 \
    PHP_DISPLAY_STARTUP_ERRORS=0 \
    PHP_EXPOSE_PHP=0

COPY docker/producao/Caddyfile /etc/frankenphp/Caddyfile
COPY --from=dependencias /var/www/html .
USER root
# A cópia descarta a permissão de abrir portas baixas, que impede o início em hospedagens com privilégios restritos.
RUN cp /usr/local/bin/frankenphp /tmp/frankenphp \
    && mv /tmp/frankenphp /usr/local/bin/frankenphp \
    && chown -R www-data:www-data storage bootstrap/cache
USER www-data

EXPOSE 8080
HEALTHCHECK --interval=30s --timeout=5s --start-period=60s --start-interval=2s \
    CMD curl -fsS -o /dev/null "http://127.0.0.1:${PORT}/up" || exit 1

ENTRYPOINT ["sh", "docker/producao/iniciar.sh"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]
