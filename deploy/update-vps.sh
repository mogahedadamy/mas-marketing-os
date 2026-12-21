#!/usr/bin/env bash
# MAS Marketing OS — Safe One-Command VPS Updater (automatic backup -> pull -> rebuild -> migrate -> verify)
set -euo pipefail

APP_DIR="$(cd "$(dirname "$0")/.." && pwd)"
COMPOSE_FILE="$APP_DIR/deploy/compose.prod.yaml"
BACKUP_STAMP="$(date -u +%Y%m%d-%H%M%S)"

cd "$APP_DIR"

echo "==> 1/5 إنشاء نسخة احتياطية تلقائية قبل التحديث..."
docker compose -f "$COMPOSE_FILE" exec -T app \
    php artisan mas:backup --output="/app/storage/app/backups/pre-update-${BACKUP_STAMP}.json"

echo "==> 2/5 جلب أحدث التحديثات من GitHub..."
git pull --ff-only

echo "==> 3/5 إعادة بناء الحاويات وتشغيل الترحيلات..."
docker compose -f "$COMPOSE_FILE" build
docker compose -f "$COMPOSE_FILE" up -d
docker compose -f "$COMPOSE_FILE" exec -T app php artisan migrate --force
docker compose -f "$COMPOSE_FILE" exec -T app php artisan config:cache

echo "==> 4/5 إعادة تشغيل العامل والمجدول..."
docker compose -f "$COMPOSE_FILE" restart worker scheduler

echo "==> 5/5 فحص الجاهزية والصحة..."
docker compose -f "$COMPOSE_FILE" exec -T app php artisan mas:doctor
echo "Health: $(curl -fsS http://127.0.0.1:8080/health)"
echo "تم التحديث بنجاح."
