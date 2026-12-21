#!/usr/bin/env bash
# Builds a clean, portable release archive for compatible shared hosting or bare-metal VPS.
# Contains prebuilt public/build assets and vendor (--no-dev), and NEVER includes .env, tests, or secrets.
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "$0")/.." && pwd)"
OUT_FILE="${1:-$ROOT_DIR/storage/app/mas-marketing-os-release.tar.gz}"
STAGE_DIR="$(mktemp -d /tmp/mas-release-XXXXXX)"
trap 'rm -rf "$STAGE_DIR"' EXIT

cd "$ROOT_DIR"
npm ci --no-audit --no-fund
npm run build

mkdir -p "$STAGE_DIR/mas-marketing-os"
tar -cf - \
    app artisan bootstrap composer.json composer.lock config database deploy public resources routes \
    | tar -xf - -C "$STAGE_DIR/mas-marketing-os"

rm -f "$STAGE_DIR/mas-marketing-os/database/database.sqlite"
mkdir -p \
    "$STAGE_DIR/mas-marketing-os/storage/app/backups" \
    "$STAGE_DIR/mas-marketing-os/storage/framework/cache/data" \
    "$STAGE_DIR/mas-marketing-os/storage/framework/sessions" \
    "$STAGE_DIR/mas-marketing-os/storage/framework/views" \
    "$STAGE_DIR/mas-marketing-os/storage/logs" \
    "$STAGE_DIR/mas-marketing-os/bootstrap/cache"

(
    cd "$STAGE_DIR/mas-marketing-os"
    composer install --no-interaction --prefer-dist --no-dev --optimize-autoloader
)

mkdir -p "$(dirname "$OUT_FILE")"
tar -czf "$OUT_FILE" -C "$STAGE_DIR" mas-marketing-os
echo "Release archive built: $OUT_FILE"
