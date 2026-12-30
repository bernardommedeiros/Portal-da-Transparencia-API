#!/bin/sh
set -e

if [ -z "$APP_KEY" ]; then
    echo "Defina APP_KEY. Gere uma com: echo \"base64:\$(openssl rand -base64 32)\"" >&2
    exit 1
fi

# Feito na partida, e não na construção, porque o cache guarda os valores das variáveis.
php artisan config:cache
php artisan route:cache

if [ "${MIGRAR_AO_INICIAR:-true}" = "true" ]; then
    # O banco pode estar acordando: tenta por cerca de 30 segundos antes de desistir.
    tentativa=1
    until php artisan migrate --force; do
        if [ "$tentativa" -ge 10 ]; then
            echo "As migrations falharam. Confira DB_URL e o log acima." >&2
            exit 1
        fi
        tentativa=$((tentativa + 1))
        sleep 3
    done
fi

if [ "${CRIAR_DADOS_DEMO:-false}" = "true" ]; then
    if [ -z "$ADMIN_PASSWORD" ]; then
        echo "Defina ADMIN_PASSWORD antes de criar os dados de demonstração." >&2
        exit 1
    fi
    php artisan db:seed --force
fi

exec "$@"
