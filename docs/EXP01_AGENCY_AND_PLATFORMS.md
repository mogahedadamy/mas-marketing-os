# دليل EXP-01 والأقسام السبعة وقائمة التشغيل الحي (D-021)

يوثّق هذا الدليل استكمال **MVP-04** وأدوات **QA-01** وتوسّع **EXP-01** تحت قاعدة **D-014** (مالك بشري واحد فقط، بدون تسجيل عام أو تعدد مستأجرين أو SaaS).

## 1. أقسام الوكالة السبعة (`app/Modules/Agency/`)
- [`DepartmentCatalog.php`](../app/Modules/Agency/DepartmentCatalog.php): سجل قراءة فقط لسبعة أقسام داخلية بصلاحيات خارجية `none`:
  1. الاستراتيجية والتخطيط (`strategy`)
  2. الأبحاث والجمهور (`research`)
  3. صناعة المحتوى والتحرير (`content`)
  4. التصميم والإبداع البصري (`creative`)
  5. إدارة المجتمع والتعليقات (`community`)
  6. التحليلات والقياس (`analytics`)
  7. الجودة والامتثال (`compliance`)
- [`CreativeBriefService.php`](../app/Modules/Agency/CreativeBriefService.php): يولّد موجزًا بصريًا للمسودات بأربع صيغ (`single_visual`, `carousel`, `quote_card`, `code_snippet`) مع شرائح مرتّبة، `alt_text`، و`image_prompt` آمن خالٍ من الأسرار.
- [`CommunityTriageService.php`](../app/Modules/Agency/CommunityTriageService.php): إدخال يدوي للتعليقات (بدون scraping)، تخزين مشفّر للحقول الحساسة (`comment_text`, `suggested_reply`)، تصنيف تلقائي (`lead`, `technical_question`, `sensitive`, `spam`, `feedback`)، تحذير مراجعة بشرية للتعليقات الحساسة، واعتماد بشري إلزامي قبل النسخ اليدوي (دون إرسال خارجي).

## 2. تعدد العلامات التجارية (`app/Modules/BrandMemory/BrandCatalog.php`)
- جدول `brands` (ترحيل `2026_12_21_000011_create_brands_and_platform_accounts.php`) يتيح للمالك إدارة حتى 20 علامة (مثل `Suda Technologies` و`MAS Smart Solution` و`حساباتي`) ببيانات مشفّرة (`profile_data`) وموافقة مشاركة مستقلة (`share_with_ai` / `consent_revision`).
- ترتبط المحادثات الجديدة اختياريًا بـ `brand_id`؛ ويُحفظ سياق العلامة في `brand_snapshot` مع تحقق fail-closed في `BrandMemory::forAi()` عند سحب الموافقة.

## 3. سجل المنصات الرسمية (`app/Modules/Platforms/`)
محوّلات منفصلة وفق [`PlatformContract.php`](../app/Modules/Platforms/PlatformContract.php) دون scraping أو أتمتة غير مصرح بها:
- **LinkedIn** (`3000` حرف): الأولوية الأولى، مربوط بـ `LinkedInCapabilities`.
- **X (Twitter)** (`280` حرف): إعداد مسودات ونسخ يدوي حتى اعتماد مفاتيح X API v2 الرسمية.
- **Instagram** (`2200` حرف): مسودات وموجز بصري ونسخ يدوي حتى اعتماد Meta Graph API.
- **Facebook Pages** (`5000` حرف): مسودات ونسخ يدوي للصفحات التجارية فقط عند اعتماد Meta Graph API.
- يمنع `EditDraft` وضع `linkedin_api` على غير LinkedIn، ويفرض حد الأحرف الخاص بكل منصة.
- جدول `platform_accounts` يسجّل أسماء الحسابات ومعرّفاتها المرتبطة بكل علامة دون تخزين أي أسرار.

## 4. فحص التشغيل الحي (`mas:pilot-check`)
أمر CLI خالٍ من الأسرار لعرض جاهزية التشغيل الحي:
```bash
php artisan mas:pilot-check
php artisan mas:pilot-check --json
```
يفحص: تفعيل `MAS_AI_DRIVER=ai` وإعداد المالك، ربط هوية LinkedIn OAuth، صلاحية النشر `w_member_social`، صلاحية التحليلات `r_member_postAnalytics`، وحالة `GlobalKillSwitch`.

## 5. الترحيلات والمسارات والنسخ الاحتياطي
- الترحيلات الجديدة:
  - `2026_12_21_000010_create_agency_specialist_tables.php` (`creative_briefs`, `community_items`)
  - `2026_12_21_000011_create_brands_and_platform_accounts.php` (`brands`, `platform_accounts`, `conversations.brand_id`)
- المسارات الجديدة (تحت `auth`):
  - `POST /drafts/{draft}/creative-brief`
  - `POST /community/items`, `POST /community/items/{item}/approve`, `POST /community/items/{item}/copy`, `POST /community/items/{item}/dismiss`
  - `POST /brands`, `POST /brands/{brand}`, `DELETE /brands/{brand}`
  - `POST /platforms/accounts`, `DELETE /platforms/accounts/{account}`
- يشمل [`WorkspaceBackup.php`](../app/Modules/Operations/WorkspaceBackup.php) الجداول الأربعة الجديدة مع الحفاظ على التشفير.
- آلية التحديث على الخادم الحي: `sudo bash /opt/mas-marketing-os/deploy/update-vps.sh`.
