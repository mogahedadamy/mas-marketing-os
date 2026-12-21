# LI-02 — محرك النشر والجدولة والصلاحيات والتحليلات والتدقيق

تاريخ المراجعة والتوثيق: `2026-12-21` · الفرع: `codex/foundation-01` · النطاق: تثبيت شخصي لمالك بشري واحد (D-014).
الوضع الافتراضي يبقى آمنًا ومعزولًا: `MAS_AI_DRIVER=mock` و`MAS_LINKEDIN_ENABLED=false` و`MAS_LINKEDIN_PUBLISH_ENABLED=false` و`MAS_LINKEDIN_ANALYTICS_ENABLED=false`. لا يوجد تفعيل حي أو نشر خارجي أو ربط حساب حقيقي ضمن هذه الدفعة.

## 1. مصفوفة صلاحيات LinkedIn الرسمية (مراجعة 2026-12-21)

تُفصل الهوية (`openid`, `profile`) بشكل تام عن النشر (`w_member_social`) وعن التحليلات (`r_member_postAnalytics`) وعن التعليقات (`r_member_social`):

| القدرة | الحالة الافتراضية | النطاقات / الشروط الرسمية | المرجع الرسمي |
|---|---|---|---|
| هوية الحساب الشخصي | `needs_permission` → `supported` بعد الربط | `openid`, `profile` + `MAS_LINKEDIN_ENABLED=true` (لا تمنح نشرًا أبدًا) | [Sign In with LinkedIn using OpenID Connect](https://learn.microsoft.com/en-us/linkedin/consumer/integrations/self-serve/sign-in-with-linkedin-v2) |
| نشر منشور نصي رسمي | `needs_permission` (أو `blocked` عند الإيقاف العام) | `w_member_social` + `MAS_LINKEDIN_PUBLISH_ENABLED=true` + موافقة نسخة محددة | [Posts API (`POST /rest/posts`)](https://learn.microsoft.com/en-us/linkedin/marketing/community-management/shares/posts-api) · [Versioning (`LinkedIn-Version`)](https://learn.microsoft.com/en-us/linkedin/marketing/versioning) |
| قراءة تحليلات المنشورات | `needs_permission` | `r_member_postAnalytics` + `MAS_LINKEDIN_ANALYTICS_ENABLED=true` + موافقة Community Management API | [Member Post Statistics (`memberCreatorPostAnalytics`)](https://learn.microsoft.com/en-us/linkedin/marketing/community-management/members/post-statistics) |
| الرد على التعليقات والرسائل | `manual_only` | مراجعة بشرية ونسخ/رد يدوي؛ الصلاحيات مقيّدة ببرامج معتمدة | [Community Management Overview](https://learn.microsoft.com/en-us/linkedin/marketing/community-management/community-management-overview) |
| الأتمتة الجماعية / التحايل | `blocked` | محظور دائمًا (D-005 / D-009): لا scraping ولا تفاعل وهمي | [LinkedIn Automated Activity Policy](https://www.linkedin.com/help/linkedin/answer/a1341387/) |

عند غياب إذن النشر أو انتهاء الرمز أو فصل الحساب، يتاح زر **«نسخ للنشر اليدوي»** (`POST /drafts/{draft}/manual-copy`) ويسجل الحدث في `audit_logs` بوضع `manual` دون ادعاء نشر خارجي.

## 2. عقود API والمسارات (جميعها تحت مصادقة المالك `auth` + `EnsureInstallationOwner`)

| المسار | الدالة / الوحدة | الوظيفة والضوابط |
|---|---|---|
| `POST /safety/kill-switch` | `SafetyController::toggleKillSwitch` → `GlobalKillSwitch` | تفعيل/تعطيل مفتاح الإيقاف العام (`paused`, `reason?`). يوقف AI الحي والنشر/التحليلات الخارجية ويحوّل الجدولة الخارجية المعلقة إلى `paused`. لا يطلق المتراكم تلقائيًا عند الاستئناف. |
| `POST /safety/timezone` | `SafetyController::updateTimezone` → `GlobalKillSwitch` | حفظ المنطقة الزمنية (IANA) المعتمدة لعرض وجدولة المواعيد (التخزين دائمًا UTC). |
| `POST /drafts/{draft}/edit` | `DraftController::edit` → `EditDraft` | تعديل النص (`<=3000` حرف)، وضع التنفيذ (`mock`/`linkedin_api`/`manual`)، الوجهة، أو موعد الجدولة. ينشئ سجل `draft_versions` جديدًا، يرفع `revision`، **يلغي صلاحية الموافقة السابقة**، ويلغي أي جدولة معلقة للنسخة القديمة. يرفض النسخ القديمة من الخادم. |
| `POST /drafts/{draft}/approve` | `DraftController::approve` → `DraftDecisions` | يربط بصمة SHA-256 (`ApprovalFingerprint`) بـ: `draft_id`, `owner_id`, `revision`, `content`, `platform`, `destination`, `execution_mode`, `scheduled_for (UTC)`, `schedule_timezone`. |
| `POST /drafts/{draft}/schedule` | `PublicationController::schedule` → `SchedulePublication` | جدولة أو إدراج فوري بمفتاح تفرد `idempotency_key` فريد في قاعدة البيانات، مع تحقق الموافقة والإيقاف العام والصلاحية والموعد المستقبلي. |
| `POST /drafts/{draft}/manual-copy` | `PublicationController::manualCopy` → `ManageSchedule` | تسجيل النسخ اليدوي في `audit_logs` دون تعديل حالة النشر الخارجي. |
| `POST /publications/{publication}/reschedule` | `PublicationController::reschedule` → `ManageSchedule` | إلغاء الجدولة السابقة وتحديث الموعد كنسخة مسودة جديدة تتطلب موافقة جديدة صريحة. |
| `POST /publications/{publication}/cancel` | `PublicationController::cancel` → `ManageSchedule` | إلغاء قبل الإرسال (متاح دائمًا حتى أثناء تفعيل مفتاح الإيقاف العام). |
| `POST /publications/{publication}/analytics/sync` | `PublicationController::syncAnalytics` → `PostAnalyticsService` | مزامنة إحصاءات منشور مؤكد فقط عند توفر إذن `r_member_postAnalytics` وتفعيل الخادم وإطفاء الإيقاف العام؛ تحافظ القيم غير المقاسة على `null` ولا تتحول إلى أصفار. |

## 3. محرك النشر والجدولة ومنع التكرار وتصنيف الأخطاء

- **العزل والحجز المرحلي (`PublicationWorker` + `ExecutePublication`):**
  1. قفل صف `draft` ثم `publication` في معاملة قصيرة، إعادة فحص الموافقة والبصمة والإيقاف العام والصلاحية ووقت الاستحقاق (منع التنفيذ المبكر)، ثم منح `claim_token` بمهلة 45 ثانية.
  2. تنفيذ طلب `POST https://api.linkedin.com/rest/posts` بترويسات `LinkedIn-Version` و`X-Restli-Protocol-Version: 2.0.0` وبلا redirects **خارج أي معاملة قاعدة بيانات**.
  3. إقفال النتيجة في معاملة قصيرة محروسة بـ `claim_token` وعدم الإلغاء، بحيث لا تستطيع استجابة متأخرة الكتابة فوق عملية ملغاة أو منتهية الحجز.
- **تصنيف الأخطاء (`LinkedInPublisher`):**
  - `201 Created` مع `x-restli-id` صالح (`urn:li:(share|ugcPost):...`): نجاح مؤكد `published`.
  - `401` / `403` / `4xx`: فشل نهائي (`unauthorized` / `forbidden` / `client_rejected`) دون إعادة تلقائية.
  - `429`: احترام `Retry-After` (مقيد بين 60 و86400 ثانية) وإعادة جدولة محدودة ضمن `max_attempts = 3`.
  - `5xx` أو `ConnectionException` / timeout أو `3xx` أو `201` بلا `x-restli-id`: حالة `uncertain` وإيقاف الإعادة التلقائية منعًا لنشر مكرر حتى التحقق البشري.
- **سياسة المواعيد الفائتة (`PublicationDispatcher`):**
  - إذا فات موعد مجدول بأكثر من نافذة السماح (`MAS_SCHEDULE_GRACE_MINUTES=15`) أثناء توقف الخدمة، تتحول العملية إلى `missed` دون إرسال دفعة متأخرة تلقائيًا.

## 4. متغيرات البيئة (بدون أسرار)

```dotenv
MAS_LINKEDIN_ENABLED=false
MAS_LINKEDIN_PUBLISH_ENABLED=false
MAS_LINKEDIN_ANALYTICS_ENABLED=false
MAS_LINKEDIN_API_VERSION=202611
MAS_SCHEDULE_GRACE_MINUTES=15
```

## 5. الترحيلات والترقية والتراجع

- `2026_12_21_000007_create_safety_and_audit_tables.php`: يضيف `safety_controls` و`audit_logs` وعمود `granted_scopes` (nullable) على `linkedin_connections` دون كشف `sub` أو منح أي صلاحية لربط قائم.
- `2026_12_21_000008_create_publishing_and_analytics_tables.php`: يضيف أعمدة الوجهة والجدولة بقيم افتراضية `mock` على `drafts`، وينشئ `draft_versions` و`publications` و`post_analytics_snapshots`. المسودات المعتمدة مسبقًا في وضع Mock تظل صالحة للمحاكاة فقط ولا تكتسب أي إذن نشر خارجي.
- **الترقية الآمنة:** خذ نسخة احتياطية للقاعدة و`APP_KEY` أولًا، ثم `php artisan migrate --force`، ثم `npm ci && npm run build` وأعد تشغيل العامل.
- **التراجع:** استعادة النسخة الاحتياطية أو `php artisan migrate:rollback --step=2` (تحذير: يحذف جداول LI-02 الجديدة).

## 6. التشغيل على VPS والاستضافة المشتركة المتوافقة

- **VPS (Supervisor / systemd):**
  - عامل الطابور: `php artisan queue:work database --sleep=2 --tries=1 --timeout=30`
  - الجدولة (كل دقيقة عبر cron): `* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1` (تشغّل `mas:dispatch-publications` مع `withoutOverlapping(5)`).
- **الاستضافة المشتركة المتوافقة (PHP 8.4 CLI + MySQL 8.4 + Cron):**
  - جدولة كل دقيقة أو 5 دقائق بـ `flock` لمنع التداخل:
    ```sh
    flock -n /tmp/mas-dispatch.lock php /path/to/app/artisan mas:dispatch-publications
    flock -n /tmp/mas-queue.lock php /path/to/app/artisan queue:work database --stop-when-empty --max-time=50 --tries=1
    ```
  - لا توجد نقطة HTTP عامة لتشغيل العامل. إذا لم يتوفر Cron أو مهلة كافية، استخدم VPS أو عاملًا مُدارًا.
