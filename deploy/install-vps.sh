#!/usr/bin/env bash
# MAS Marketing OS — One-Command VPS Installer (Ubuntu/Debian + Docker Compose + MySQL 8.4)
# Usage:
#   sudo bash deploy/install-vps.sh
#   sudo bash deploy/install-vps.sh --domain=agency.yourdomain.com --email=owner@yourdomain.com
#   sudo bash deploy/install-vps.sh --public-http --email=owner@yourdomain.com
set -euo pipefail

APP_DIR="$(cd "$(dirname "$0")/.." && pwd)"
COMPOSE_FILE="$APP_DIR/deploy/compose.prod.yaml"
DOMAIN=""
OWNER_EMAIL=""
OWNER_NAME="Owner"
PUBLIC_HTTP=0
SETUP_CADDY=0
NON_INTERACTIVE=0

for arg in "$@"; do
    case "$arg" in
        --domain=*) DOMAIN="${arg#*=}"; SETUP_CADDY=1 ;;
        --email=*) OWNER_EMAIL="${arg#*=}" ;;
        --name=*) OWNER_NAME="${arg#*=}" ;;
        --public-http) PUBLIC_HTTP=1 ;;
        --no-caddy) SETUP_CADDY=0 ;;
        --non-interactive) NON_INTERACTIVE=1 ;;
        --help|-h)
            echo "Usage: sudo bash deploy/install-vps.sh [--domain=agency.example.com] [--public-http] [--email=you@example.com] [--name=Owner] [--no-caddy]"
            exit 0
            ;;
        *)
            echo "Unknown option: $arg" >&2
            exit 2
            ;;
    esac
done

log() { printf '\n==> %s\n' "$1"; }
rand_hex() { openssl rand -hex "$1"; }
rand_app_key() { printf 'base64:%s' "$(openssl rand -base64 32 | tr -d '\n')"; }

run_privileged() {
    if [ "$(id -u)" -eq 0 ]; then
        "$@"
    else
        sudo "$@"
    fi
}

install_docker_if_missing() {
    if command -v docker >/dev/null 2>&1 && docker compose version >/dev/null 2>&1; then
        log "Docker وDocker Compose متوفران بالفعل."
        return
    fi

    log "تثبيت Docker Engine وDocker Compose..."
    export DEBIAN_FRONTEND=noninteractive
    run_privileged apt-get update -y
    run_privileged apt-get install -y ca-certificates curl gnupg openssl
    curl -fsSL https://get.docker.com | run_privileged sh
    run_privileged systemctl enable --now docker
}

install_caddy_if_requested() {
    [ "$SETUP_CADDY" -eq 1 ] && [ -n "$DOMAIN" ] || return 0
    if ! command -v caddy >/dev/null 2>&1; then
        log "تثبيت Caddy لتفعيل HTTPS تلقائيًا للدومين $DOMAIN..."
        export DEBIAN_FRONTEND=noninteractive
        run_privileged apt-get update -y
        run_privileged apt-get install -y debian-keyring debian-archive-keyring apt-transport-https curl
        curl -1sLf 'https://dl.cloudsmith.io/public/caddy/stable/gpg.key' | run_privileged gpg --dearmor -o /usr/share/keyrings/caddy-stable-archive-keyring.gpg
        curl -1sLf 'https://dl.cloudsmith.io/public/caddy/stable/debian.deb.txt' | run_privileged tee /etc/apt/sources.list.d/caddy-stable.list >/dev/null
        run_privileged apt-get update -y
        run_privileged apt-get install -y caddy
    fi

    log "تهيئة Caddy Reverse Proxy لـ https://$DOMAIN -> 127.0.0.1:8080..."
    printf '%s {\n    encode zstd gzip\n    reverse_proxy 127.0.0.1:8080\n}\n' "$DOMAIN" \
        | run_privileged tee /etc/caddy/Caddyfile >/dev/null
    run_privileged systemctl enable --now caddy
    run_privileged systemctl reload caddy
}

prepare_env() {
    cd "$APP_DIR"
    if [ -f .env ]; then
        log "تم العثور على ملف .env قائم — سيتم الاحتفاظ به وبمفتاح APP_KEY الحالي دون تعديل."
        chmod 600 .env
        return
    fi

    log "إنشاء ملف .env آمن بكلمات مرور عشوائية ومفتاح APP_KEY جديد..."
    local app_url secure_cookie http_bind db_pass root_pass app_key
    if [ -n "$DOMAIN" ]; then
        app_url="https://${DOMAIN}"
        secure_cookie="true"
        http_bind="127.0.0.1:8080"
    elif [ "$PUBLIC_HTTP" -eq 1 ]; then
        local ip
        ip="$(hostname -I 2>/dev/null | awk '{print $1}')"
        app_url="http://${ip:-127.0.0.1}:8080"
        secure_cookie="false"
        http_bind="0.0.0.0:8080"
    else
        app_url="http://127.0.0.1:8080"
        secure_cookie="false"
        http_bind="127.0.0.1:8080"
    fi

    db_pass="$(rand_hex 24)"
    root_pass="$(rand_hex 24)"
    app_key="$(rand_app_key)"

    cp .env.example .env
    sed -i "s|^APP_ENV=.*|APP_ENV=production|" .env
    sed -i "s|^APP_DEBUG=.*|APP_DEBUG=false|" .env
    sed -i "s|^APP_KEY=.*|APP_KEY=${app_key}|" .env
    sed -i "s|^APP_URL=.*|APP_URL=${app_url}|" .env
    sed -i "s|^DB_CONNECTION=.*|DB_CONNECTION=mysql|" .env
    sed -i "s|^DB_HOST=.*|DB_HOST=db|" .env
    sed -i "s|^DB_PASSWORD=.*|DB_PASSWORD=${db_pass}|" .env
    cat >> .env <<EOF

# Auto-generated deployment settings (kept out of Git)
MYSQL_ROOT_PASSWORD=${root_pass}
SESSION_SECURE_COOKIE=${secure_cookie}
MAS_HTTP_BIND=${http_bind}
EOF
    chmod 600 .env
}

main() {
    command -v openssl >/dev/null 2>&1 || { echo "openssl is required." >&2; exit 1; }
    install_docker_if_missing
    prepare_env

    cd "$APP_DIR"
    log "بناء حاويات MAS Marketing OS (Nginx + PHP 8.4-FPM + Worker + Scheduler + MySQL 8.4)..."
    docker compose -f "$COMPOSE_FILE" build

    log "تشغيل قاعدة البيانات MySQL 8.4 وانتظار الجاهزية..."
    docker compose -f "$COMPOSE_FILE" up -d db

    log "تشغيل ترحيلات قاعدة البيانات..."
    docker compose -f "$COMPOSE_FILE" run --rm app php artisan migrate --force

    log "تشغيل خدمات الويب والعامل والمجدول..."
    docker compose -f "$COMPOSE_FILE" up -d

    # Create single installation owner if none exists yet (no tinker dependency in --no-dev builds).
    local owner_count
    owner_count="$(docker compose -f "$COMPOSE_FILE" exec -T app php -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); echo App\Models\User::count();' 2>/dev/null | tr -dc '0-9' || echo 0)"
    if [ "${owner_count:-0}" = "0" ] && [ "$NON_INTERACTIVE" -eq 0 ]; then
        if [ -z "$OWNER_EMAIL" ]; then
            read -r -p "أدخل البريد الإلكتروني لحساب المالك الوحيد: " OWNER_EMAIL
        fi
        log "إنشاء حساب المالك الوحيد (D-014)..."
        docker compose -f "$COMPOSE_FILE" exec app php artisan mas:owner-create "$OWNER_EMAIL" --name="$OWNER_NAME"
    elif [ "${owner_count:-0}" != "0" ]; then
        log "حساب المالك الوحيد موجود مسبقًا — تم تخطي خطوة الإنشاء."
    fi

    install_caddy_if_requested

    log "التحقق من الجاهزية (mas:doctor + /health)..."
    docker compose -f "$COMPOSE_FILE" exec -T app php artisan config:cache
    docker compose -f "$COMPOSE_FILE" exec -T app php artisan mas:doctor

    local health_ok=0
    for _ in $(seq 1 20); do
        if curl -fsS http://127.0.0.1:8080/health >/dev/null 2>&1; then
            health_ok=1
            break
        fi
        sleep 1
    done
    if [ "$health_ok" -ne 1 ]; then
        echo "فشل فحص /health — راجع السجلات: docker compose -f $COMPOSE_FILE logs --tail=50" >&2
        exit 1
    fi

    local final_url
    final_url="$(grep '^APP_URL=' .env | cut -d= -f2-)"
    printf '\n============================================================\n'
    printf 'تم تثبيت MAS Marketing OS بنجاح!\n'
    printf 'رابط الدخول: %s/login\n' "$final_url"
    printf 'حالة الصحة: %s\n' "$(curl -fsS http://127.0.0.1:8080/health)"
    printf 'تنبيه مهم: احفظ قيمة APP_KEY من %s/.env في مكان آمن منفصل.\n' "$APP_DIR"
    printf 'الوضع الافتراضي آمن (Mock / LinkedIn معطّل) حتى تقرر التفعيل.\n'
    printf 'لتحديث الخادم لاحقًا بأمان مع نسخة احتياطية: sudo bash %s/deploy/update-vps.sh\n' "$APP_DIR"
    printf '============================================================\n'
}

main "$@"
