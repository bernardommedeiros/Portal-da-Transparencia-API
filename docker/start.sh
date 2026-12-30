#!/bin/sh
set -e

[ -f .env ] || cp .env.example .env
grep -q '^APP_KEY=base64' .env || php artisan key:generate

php artisan migrate --seed --force
# --no-reload faz o servidor herdar as variáveis do compose; sem ele, vale o .env.
exec php artisan serve --no-reload --host=0.0.0.0 --port=8000
