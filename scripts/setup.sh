#!/usr/bin/env bash
# Creates .env with random secrets. Safe to re-run: existing values are kept.
#   scripts/setup.sh         with demo data
#   scripts/setup.sh --prod  without
set -euo pipefail
cd "$(dirname "$0")/.."
[ -f .env ] || { cp .env.example .env; chmod 600 .env; }
fill() { grep -q "^$1=.\+" .env || sed -i "s|^$1=.*|$1=$2|" .env; }
fill APP_KEY "base64:$(openssl rand -base64 32)"
fill DB_PASSWORD "$(openssl rand -hex 24)"
if [ "${1:-}" != "--prod" ]; then
  fill DEMO_PASSWORD "$(openssl rand -hex 8)"
  echo "Demo password: $(grep '^DEMO_PASSWORD=' .env | cut -d= -f2)"
fi
echo "Ready. Next: docker compose up -d --build"
