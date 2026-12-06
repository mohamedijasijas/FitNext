#!/usr/bin/env sh
set -eu
cd "$(dirname "$0")/.."
docker info >/dev/null
docker compose version
[ -f .env ] || cp .env.example .env
docker compose config --quiet
docker compose build api
docker compose up -d --wait mysql mailpit
docker compose run --rm --no-deps api composer install --no-interaction --prefer-dist
if ! grep -Eq '^APP_KEY=.+$' .env; then
    docker compose run --rm --no-deps api php artisan key:generate --ansi
fi
docker compose run --rm --no-deps api php artisan optimize:clear
docker compose run --rm --no-deps api php artisan migrate --force
docker compose up -d --wait api
docker compose exec -T api php artisan test
printf '%s\n' 'FitNext backend ready. Default API: http://localhost:8000/api/v1/health'
