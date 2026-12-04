#!/usr/bin/env bash
# Regenerates the README screenshots: shot on a 2560px wide screen into readme/origin/,
# then downscaled to 1000px wide into readme/.
# usage: readme/demo/run.sh [dashboard,logs,logs-dark-mode,bookmarks,global-search,live,features]
set -euo pipefail

DEMO="$(cd "$(dirname "$0")" && pwd)"
ROOT="$(cd "$DEMO/../.." && pwd)"
OUT="$ROOT/readme"
ONLY="${1:-}"
NET=lvdemo
PHP=lvdemo-php
PW_IMAGE=mcr.microsoft.com/playwright:v1.53.1-noble
USER_ARGS=(--user "$(id -u):$(id -g)")

cleanup() {
  docker rm -f "$PHP" >/dev/null 2>&1 || true
  docker network rm "$NET" >/dev/null 2>&1 || true
}
trap cleanup EXIT

cd "$ROOT"

echo '> build assets'
docker compose run --rm node >/dev/null

echo '> generate fake logs'
rm -rf "$DEMO/fs" "$DEMO/live.trigger"
python3 "$DEMO/genlogs.py" "$DEMO/fs" >/dev/null
mkdir -p "$DEMO/app/public/bundles"
ln -sfn /app/src/Resources/public "$DEMO/app/public/bundles/logviewer"

echo '> start demo app'
cleanup
docker network create "$NET" >/dev/null
docker compose build php >/dev/null
docker run -d --name "$PHP" --network "$NET" "${USER_ARGS[@]}" \
  -e PHP_CLI_SERVER_WORKERS=6 -e COMPOSER_HOME=/tmp/composer \
  -v "$ROOT:/app" -v "$DEMO:/demo" \
  -v "$DEMO/fs/srv:/srv" -v "$DEMO/fs/var/log:/var/log" \
  -w /demo/app log-viewer-bundle-php \
  php -d date.timezone=Europe/Prague -S 0.0.0.0:8000 -t /demo/app/public /demo/app/public/index.php >/dev/null
if [ ! -d "$DEMO/app/vendor" ]; then
  docker exec "$PHP" composer install --no-interaction --no-scripts --quiet
fi
docker exec "$PHP" rm -rf /tmp/demo-cache

echo '> install playwright'
docker run --rm "${USER_ARGS[@]}" -e HOME=/tmp -v "$DEMO:/demo" -w /demo "$PW_IMAGE" \
  sh -c '[ -d node_modules/playwright ] || npm install --silent --no-audit --no-fund' >/dev/null

echo '> take screenshots: readme/origin (2560px screen) + readme (downscaled to 1000px)'
rm -f "$DEMO/live.trigger"
python3 "$DEMO/live_append.py" "$DEMO/fs/srv/shop/var/log" "$DEMO/live.trigger" &
APPEND_PID=$!
docker run --rm --network "$NET" "${USER_ARGS[@]}" -e HOME=/tmp \
  -v "$DEMO:/demo" -v "$OUT:/out" -w /demo "$PW_IMAGE" \
  node shoot.cjs "http://$PHP:8000" /out "$ONLY"
kill "$APPEND_PID" 2>/dev/null || true
rm -f "$DEMO/live.trigger"
