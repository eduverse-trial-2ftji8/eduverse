#!/usr/bin/env bash
# Boot a real API + a real database + the production Next.js build, then run the
# Playwright suite against them. Used locally and by CI.
#
# Required env (defaults in brackets):
#   DB_HOST [127.0.0.1] DB_PORT [5432] DB_DATABASE [eduverse_e2e] DB_USERNAME [postgres] DB_PASSWORD []
set -euo pipefail

WEB_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
API_DIR="${API_DIR:-$WEB_DIR/../api}"
API_PORT="${API_PORT:-8000}"
WEB_PORT="${WEB_PORT:-3000}"

export DB_HOST="${DB_HOST:-127.0.0.1}"
export DB_PORT="${DB_PORT:-5432}"
export DB_DATABASE="${DB_DATABASE:-eduverse_e2e}"
export DB_USERNAME="${DB_USERNAME:-postgres}"
export DB_PASSWORD="${DB_PASSWORD:-}"
export APP_ENV="${APP_ENV:-local}"
# E2E logs in many times from one IP; relax the login throttle for the run.
export LOGIN_THROTTLE="${LOGIN_THROTTLE:-500}"

cleanup() {
  [[ -n "${API_PID:-}" ]] && kill "$API_PID" 2>/dev/null || true
  [[ -n "${WEB_PID:-}" ]] && kill "$WEB_PID" 2>/dev/null || true
}
trap cleanup EXIT

wait_for() {
  local url="$1" name="$2"
  for _ in $(seq 1 90); do
    if curl -fsS "$url" >/dev/null 2>&1; then
      echo "✓ $name ready"
      return 0
    fi
    sleep 1
  done
  echo "✗ $name did not start" >&2
  return 1
}

if [[ "${SKIP_BUILD:-0}" != "1" ]]; then
  echo "→ building the web app"
  (cd "$WEB_DIR" && npm run build)
fi

echo "→ migrating and seeding $DB_DATABASE"
(cd "$API_DIR" && php artisan migrate:fresh --seed --force)

echo "→ starting API on :$API_PORT"
(cd "$API_DIR" && exec php -S "127.0.0.1:$API_PORT" -t public public/index.php >/tmp/eduverse-e2e-api.log 2>&1) &
API_PID=$!
wait_for "http://127.0.0.1:$API_PORT/api/v1/health" "API"

echo "→ starting web on :$WEB_PORT"
(cd "$WEB_DIR" && exec env NEXT_PUBLIC_API_URL="http://127.0.0.1:$API_PORT" npx next start -p "$WEB_PORT" >/tmp/eduverse-e2e-web.log 2>&1) &
WEB_PID=$!
wait_for "http://127.0.0.1:$WEB_PORT/login" "web"

cd "$WEB_DIR"
E2E_BASE_URL="http://127.0.0.1:$WEB_PORT" npx playwright test "$@"
