#!/usr/bin/env bash
# Runs the backend tests in a container, with real Tesseract and PostgreSQL.
set -euo pipefail
cd "$(dirname "$0")/.."
docker build -q --target dev -t expenses-test -f docker/php/Dockerfile . >/dev/null
docker compose up -d --wait postgres
docker run --rm --network expenses_default \
  -e DB_PASSWORD="$(grep '^DB_PASSWORD=' .env | cut -d= -f2)" \
  expenses-test php artisan test "$@"
