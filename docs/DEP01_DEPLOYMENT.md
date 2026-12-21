# DEP-01 — دليل التشغيل والنشر والنسخ الاحتياطي (النسخة الأولى القابلة للاستخدام)

تاريخ التوثيق: `2026-12-21` · الفرع: `main` / `codex/foundation-01` · النطاق: منصة شخصية لمالك بشري واحد (D-014).
الوضع الافتراضي آمن دائمًا (`MAS_AI_DRIVER=mock`, `MAS_LINKEDIN_ENABLED=false`, `MAS_LINKEDIN_PUBLISH_ENABLED=false`, `MAS_LINKEDIN_ANALYTICS_ENABLED=false`). أي تفعيل حي لـ AI أو LinkedIn يبقى قرارًا مستقلاً للمالك عبر متغيرات البيئة وإعدادات الوكالة.

---

## 0. التثبيت الفوري بأمر واحد على VPS (Ubuntu / Debian)

لأن المستودع خاص (`private`)، شغّل هذا الأمر الواحد على خادمك (سيطلب اسم المستخدم ورمز GitHub PAT أو يستخدم مفتاح SSH لديك، ثم يثبّت Docker وMySQL 8.4 وNginx وPHP 8.4-FPM والعامل والمجدول ويولّد كلمات مرور عشوائية ومفتاح `APP_KEY` وينشئ حسابك الوحيد ويفحص `/health`):

- **مع دومين وشهادة HTTPS تلقائية عبر Caddy (الموصى به للإنتاج):**
  ```bash
  git clone https://github.com/mogahedadamy/mas-marketing-os.git /opt/mas-marketing-os && sudo bash /opt/mas-marketing-os/deploy/install-vps.sh --domain=agency.yourdomain.com
  ```
- **لتجربة سريعة مباشرة عبر عنوان IP الخادم (HTTP على المنفذ 8080 قبل ربط دومين):**
  ```bash
  git clone https://github.com/mogahedadamy/mas-marketing-os.git /opt/mas-marketing-os && sudo bash /opt/mas-marketing-os/deploy/install-vps.sh --public-http
  ```
- **التحديث الآمن لاحقًا بأمر واحد (نسخة احتياطية تلقائية ← جلب ← إعادة بناء ← ترحيلات ← فحص صحة):**
  ```bash
  sudo bash /opt/mas-marketing-os/deploy/update-vps.sh
  ```

---

## 1. مسار النشر الأول: VPS عبر Docker Compose (يدويًا)

يوفر [deploy/compose.prod.yaml](../deploy/compose.prod.yaml) و[deploy/Dockerfile.prod](../deploy/Dockerfile.prod) و[deploy/nginx.conf](../deploy/nginx.conf) بيئة إنتاجية متكاملة (Nginx + PHP 8.4-FPM + Worker + Scheduler + MySQL 8.4) مع فصل المهام الخلفية وتعطيل تسجيل query string لمسار `/linkedin/callback`.

```bash
# 1. استنساخ الفرع وتجهيز .env الخاص بالخادم (لا تحفظه في Git)
cp .env.example .env
# اضبط في .env:
#   APP_ENV=production
#   APP_DEBUG=false
#   APP_URL=https://agency.yourdomain.com
#   SESSION_SECURE_COOKIE=true
#   DB_PASSWORD=<كلمة مرور عشوائية قوية>
#   MYSQL_ROOT_PASSWORD=<كلمة مرور root مختلفة وقوية>

# 2. بناء وتشغيل قاعدة البيانات
docker compose -f deploy/compose.prod.yaml build
docker compose -f deploy/compose.prod.yaml up -d db

# 3. توليد APP_KEY وحفظه في .env (احتفظ بنسخة آمنة منفصلة من APP_KEY!)
docker compose -f deploy/compose.prod.yaml run --rm app php artisan key:generate --show

# 4. تشغيل الترحيلات وإنشاء حساب المالك الوحيد (D-014)
docker compose -f deploy/compose.prod.yaml run --rm app php artisan migrate --force
docker compose -f deploy/compose.prod.yaml run --rm app php artisan mas:owner-create owner@yourdomain.com --name="المالك"

# 5. تشغيل جميع الخدمات والتحقق من الجاهزية
docker compose -f deploy/compose.prod.yaml up -d
docker compose -f deploy/compose.prod.yaml exec app php artisan mas:doctor
curl -sS http://127.0.0.1:8080/health
```

ضع Nginx أو Caddy أمام `127.0.0.1:8080` لتوفير HTTPS/TLS تلقائيًا.

---

## 2. مسار النشر الثاني: VPS تقليدي (Nginx + PHP-FPM 8.4 + Supervisor)

1. وجّه `root` في Nginx إلى مجلد `public/` فقط، واضبط تعطيل تسجيل query string على `/linkedin/callback` كما في [deploy/nginx.conf](../deploy/nginx.conf).
2. ثبّت التبعيات وابنِ الأصول:
   ```bash
   composer install --no-interaction --prefer-dist --no-dev --optimize-autoloader
   npm ci --no-audit --no-fund && npm run build
   php artisan migrate --force
   php artisan mas:owner-create owner@yourdomain.com
   php artisan mas:doctor
   ```
3. انسخ [deploy/supervisor.conf](../deploy/supervisor.conf) إلى `/etc/supervisor/conf.d/mas-marketing-os.conf` وفعّله لتشغيل `queue:work` و`schedule:work` بشكل دائم.

---

## 3. مسار النشر الثالث: الاستضافة المشتركة المتوافقة (Shared Hosting)

**الحد الأدنى الإلزامي:** PHP 8.4 CLI + إضافات (`pdo_mysql`, `mbstring`, `openssl`, `curl`, `xml`, `fileinfo`, `tokenizer`, `ctype`) + MySQL 8.4 + HTTPS + `document root` على `public/` + Cron.

1. ابنِ حزمة الإصدار النظيفة على جهاز التطوير أو CI (بلا `.env` ولا اختبارات ولا أسرار):
   ```bash
   bash deploy/build-shared-bundle.sh
   ```
2. ارفع الأرشيف وفكّ ضغطه خارج `public_html`، واجعل `public_html` يشير إلى `public/` فقط، وأنشئ `.env` على الخادم ثم شغّل:
   ```bash
   php artisan migrate --force
   php artisan mas:owner-create owner@yourdomain.com
   php artisan mas:doctor
   ```
3. أضف وظيفة Cron كل دقيقة باستخدام [deploy/shared-hosting-cron.sh](../deploy/shared-hosting-cron.sh) المحمي ضد التداخل (`flock` / `mkdir`):
   ```cron
   * * * * * /home/USER/mas-marketing-os/deploy/shared-hosting-cron.sh >> /home/USER/mas-cron.log 2>&1
   ```
4. **وضع التشغيل المحدود:** إن لم يتوفر Cron أو لم يعمل المجدول، تعرض الواجهة داخل «الإعدادات ← الأمان والنشر ← جاهزية التشغيل والاستضافة» و`mas:doctor` حالة **«وضع التشغيل المحدود»** بوضوح، وتبقى المسودات والموافقات والنسخ اليدوي متاحة بالكامل دون كسر التطبيق.

---

## 4. النسخ الاحتياطي والاستعادة المحمولة (`mas:backup` / `mas:restore`)

يعمل النظام بنفس الطريقة على **MySQL 8.4** و**SQLite** دون اشتراط `mysqldump`:

```bash
# تصدير نسخة احتياطية مشفّرة الحقول مع بصمة SHA-256 (بصلاحيات ملف 0600)
php artisan mas:backup --output=/secure/backups/mas-$(date -u +%Y%m%d).json

# الاستعادة الذرّية مع التحقق من البصمة وقيد المالك الوحيد (D-014)
php artisan mas:restore /secure/backups/mas-20261221.json --force
```

- **تنبيه أمني حرج:** تبقى الحقول المشفّرة (ذاكرة العلامة، مفتاح المزوّد، رموز LinkedIn) مشفّرة داخل ملف النسخة الاحتياطية ولا تظهر كنص صريح أبدًا؛ احفظ `APP_KEY` في مكان آمن منفصل عن ملفات النسخ الاحتياطي لأن فقده يمنع فك التشفير بعد الاستعادة.

---

## 5. نقاط الفحص والمراقبة
- `GET /health` (عام، بدون أسرار أو إصدارات): يعيد `{"status":"ok","db":true}` أو HTTP `503` عند تعذر الاتصال بقاعدة البيانات.
- `GET /system/readiness` (لمالك الجلسة المصادق عليه فقط): يعيد فحوص PHP والإضافات و`APP_KEY` و`APP_DEBUG` ووضع الاستضافة (`active_worker` أو `limited_manual`) وعدد المهام المعلقة/الفاشلة والمجدولة.
- `php artisan mas:doctor`: فحص سطر أوامر سريع قبل وبعد أي تحديث.
