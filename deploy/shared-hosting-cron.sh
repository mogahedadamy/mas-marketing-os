#!/usr/bin/env bash
# Non-overlapping cron runner for compatible shared hosting (PHP 8.4 CLI + MySQL 8.4 + Cron).
# Example crontab (every minute):
#   * * * * * /home/USER/mas-marketing-os/deploy/shared-hosting-cron.sh >> /home/USER/mas-cron.log 2>&1
set -euo pipefail

APP_DIR="${MAS_APP_DIR:-$(cd "$(dirname "$0")/.." && pwd)}"
PHP_BIN="${MAS_PHP_BIN:-php}"
LOCK_DIR="${MAS_LOCK_DIR:-/tmp}"

mkdir -p "$LOCK_DIR"

if command -v flock >/dev/null 2>&1; then
    flock -n "$LOCK_DIR/mas-dispatch.lock" "$PHP_BIN" "$APP_DIR/artisan" mas:dispatch-publications || true
    flock -n "$LOCK_DIR/mas-queue.lock" "$PHP_BIN" "$APP_DIR/artisan" queue:work database --stop-when-empty --max-time=50 --tries=1 --timeout=30 || true
else
    # Fallback lock directory atomicity when flock is absent on shared hosts.
    if mkdir "$LOCK_DIR/mas-cron.lockdir" 2>/dev/null; then
        trap 'rmdir "$LOCK_DIR/mas-cron.lockdir" 2>/dev/null || true' EXIT
        "$PHP_BIN" "$APP_DIR/artisan" mas:dispatch-publications || true
        "$PHP_BIN" "$APP_DIR/artisan" queue:work database --stop-when-empty --max-time=50 --tries=1 --timeout=30 || true
    fi
fi
