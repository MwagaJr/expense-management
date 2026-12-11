#!/usr/bin/env bash
# Full-stack test in a throwaway copy of the system. Also produces the screenshots and video in docs/media.
set -euo pipefail
cd "$(dirname "$0")/../.."
export WEB_PORT=8091 APP_URL=http://localhost:8091 SANCTUM_STATEFUL_DOMAINS=localhost:8091
# Never spend the owner's OpenAI credit on a test run.
export OPENAI_API_KEY=
compose() { docker compose -p expenses-e2e "$@"; }
trap 'compose logs --tail=60 app worker > "${TMPDIR:-/tmp}/expenses-e2e.log" 2>&1 || true; compose down -v --remove-orphans >/dev/null 2>&1' EXIT
compose down -v --remove-orphans >/dev/null 2>&1 || true
compose up -d --wait
[ -d tools/e2e/node_modules ] || (cd tools/e2e && npm ci --no-audit --no-fund)
(cd tools/e2e && npx playwright-core install ffmpeg >/dev/null)
DEMO_PASSWORD="$(grep '^DEMO_PASSWORD=' .env | cut -d= -f2)" BASE_URL=$APP_URL node tools/e2e/test.mjs
