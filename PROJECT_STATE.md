# الحالة الحالية — MAS Marketing OS

## 2026-12-21 — QA-01 والتثبيت بأمر واحد والدمج إلى `main` (AGY / D-019)
بموافقة المالك (D-019)، أُضيف مثبّت الخادم بأمر واحد [deploy/install-vps.sh](deploy/install-vps.sh) وسكربت التحديث الآمن بالنسخ الاحتياطي التلقائي [deploy/update-vps.sh](deploy/update-vps.sh)، وطُوّر [deploy/Dockerfile.prod](deploy/Dockerfile.prod) ليشمل مرحلة `web` (Nginx 1.27 + أصول Vite متزامنة مع كل إصدار).
- **نتائج QA-01 النهائية:** `bash -n` لسكربتات النشر، `docker compose -f deploy/compose.prod.yaml config -q`، بناء حاوية `web` واجتياز `nginx -t` ووجود `/app/public/build/manifest.json`، `composer validate --strict`، `npm run typecheck`، `npm run build`، `php -l` (163 ملفًا)، SQLite **131 passed (1324 assertions)**، MySQL 8.4.13 (**130 passed / 1336 assertions** + **7 passed / 94 assertions** لـ `OperationsAndBackupTest` والتزامن)، وجميع اختبارات Chromium الثلاثة (`1440/390/320px`).
- **الدمج:** دُمج `codex/foundation-01` إلى `main` دون `force-push` لتصبح `main` جاهزة للتثبيت الفوري بأمر واحد وفق [docs/DEP01_DEPLOYMENT.md](docs/DEP01_DEPLOYMENT.md). الوضع الافتراضي يبقى آمنًا (`Mock`، `LinkedIn` معطّل).

## 2026-12-21 — DEP-01 وأول نسخة قابلة للتشغيل والاستخدام (AGY / D-018)
[دليل النشر والنسخ الاحتياطي DEP-01](docs/DEP01_DEPLOYMENT.md). نُفّذت حزمة DEP-01 كاملة ورُفعت فورًا على `codex/foundation-01` (`2233a46` فحوص الجاهزية `/health` و`/system/readiness` و`mas:doctor` والنسخ الاحتياطي/الاستعادة المحمولة `mas:backup` و`mas:restore` وحزمة `deploy/` لـ VPS والاستضافة المشتركة، `15b3a4f` واجهة تقويم المحتوى وبطاقة جاهزية التشغيل والاستضافة).
- **الاختبارات المنفذة:**
  - SQLite in-memory: **131 passed (1324 assertions)، 0 failed، 3 skipped** (اختبارات MySQL الثلاثة فقط).
  - MySQL 8.4.13 (`SELECT VERSION()` = `8.4.13`): اجتازت اختبارات `OperationsAndBackupTest` + `MySqlConcurrentAiTest` + `MySqlConcurrentPublishingTest` (**7 passed / 94 assertions**)، فوق إثبات المجموعة الكاملة السابقة (**130 passed / 1336 assertions**).
  - `php -l` لـ **163 ملف PHP**، `npm run typecheck`، `npm run build`، `GET /health` (`{"status":"ok","db":true}`)، وجميع اختبارات Chromium الثلاثة (`smoke.py`، `ai_ui_smoke.py`، `li02_ui_smoke.py`) على `1440/390/320px`: نجحت جميعها.
  - التحقق من النشر: نجح `docker compose -f deploy/compose.prod.yaml config -q` ونجح بناء حزمة الاستضافة المشتركة النظيفة `deploy/build-shared-bundle.sh` (تتضمن `public/build` و`vendor` وتخلو من `.env` والاختبارات). تعثر بناء `deploy/Dockerfile.prod` محليًا فقط عند `composer install` بسبب شهادة proxy CA داخل بيئة الصندوق المعزولة (نجحت مرحلتا Vite وتثبيت إضافات PHP 8.4).
- **جودة الكود (`mas-refactoring`):** أكبر ملف PHP `PublicationWorker.php` (315 سطرًا)، وأكبر ملف TS/TSX `PublishingHistory.tsx` (150 سطرًا).
- **الحالة التشغيلية:** النسخة الأولى جاهزة للتشغيل التجريبي على VPS أو استضافة مشتركة متوافقة وفق [DEP01_DEPLOYMENT.md](docs/DEP01_DEPLOYMENT.md)، مع بقاء الوضع الافتراضي Mock وعدم تفعيل مفاتيح حية أو دمج إلى `main`.

## 2026-12-21 — LI-02 وإغلاق فجوة MySQL 8.4 (AGY / D-017)
[دليل LI-02 والعقود والتشغيل](docs/LI02_PUBLISHING.md). نُفّذت دفعة LI-02 كاملة ورُفعت فورًا على `codex/foundation-01` (`a9abeb8` مفتاح الإيقاف العام ومصفوفة صلاحيات LinkedIn وسجل التدقيق، `6a729c1` إصدارات المسودات والجدولة ومنع التكرار ومحول LinkedIn `/rest/posts` وأساس التحليلات واختبار تزامن النشر، `e6eb552` الواجهة المتجاوبة واختبار `li02_ui_smoke.py`). لا اتصال حي أو مفاتيح حية أو نشر خارجي أو دمج إلى `main`.
- **MySQL 8.4.13 الفعلي (Docker معزول `mas_foundation_test` / `mas_ci` على `127.0.0.1:3307`، `SELECT VERSION()` = `8.4.13`):** نجح **130 اختبارًا (1336 تحققًا)، 0 فشل، 0 مؤجل**، شاملة اختبارات التزامن الثلاثة (`MySqlConcurrentAiTest` ×2 و`MySqlConcurrentPublishingTest` ×1) تحت قفل InnoDB الفعلي.
- **SQLite in-memory:** نجح **127 اختبارًا (1283 تحققًا)** مع تخطّي اختبارات MySQL الثلاثة فقط.
- **فحص الشيفرة والبناء والمتصفح:** `composer validate --strict`، `php -l` لـ **156 ملف PHP**، `npm run typecheck`، `npm run build`، وجميع اختبارات Chromium الثلاثة (`smoke.py`، `ai_ui_smoke.py`، `li02_ui_smoke.py`) على مقاسات `1440px` و`390px` و`320px` دون أخطاء صفحة أو خروج أفقي.
- **جودة الكود (`mas-refactoring`):** أكبر ملف PHP إنتاجي `PublicationWorker.php` (315 سطرًا، دون عتبة 350)، وأكبر ملف TS/TSX `PublishingHistory.tsx` (150 سطرًا، دون عتبة 300).
- **GitHub Actions:** ما زالت التشغيلات على المستودع الخاص (آخرها [50761148544](https://github.com/mogahedadamy/mas-marketing-os/actions/runs/50761148544) لـ `e6eb552`) تفشل قبل إسناد عامل (`runner_id: 0`, `runner_name: ""`, `steps: 0` خلال 6 ثوانٍ)؛ ونقاط `billing/actions` و`check-runs` تُعيد HTTP 403 لتوكن التكامل، لذا يحتاج فحص إعدادات/فوترة Actions من حساب المالك مباشرة في GitHub.

## D-017 — تسليم التطوير إلى AGY
[تعليمات الاستلام والتنفيذ](docs/AGY_HANDOFF_AR.md). مرجع D-016 السابق هو `0d37c8c3ec2c186737e0d8d23aa635c6386877a1`. ابدأ من أحدث HEAD للفرع codex/foundation-01. هذا تحديث وثائقي فقط. لم يؤكد AGY الاستلام ولم تبدأ LI-02 ضمن هذا التحديث. لا تغيير في نتائج D-016 أو صلاحيات التشغيل.

## 2026-12-21 — D-016، الحوار وتجهيز LI-01
[دليل التشغيل والخصوصية](docs/DIALOGUE_LINKEDIN.md). رفع فوري لفرع codex/foundation-01. واجهة الحوار b3a12715، محرك الحوار 2d521c41، هوية LinkedIn وإعداداتها 4ded1e5c، تصحيح رسائل الربط 59e2f963. موافقة لكل رسالة وسياق محدود، هوية فقط دون نشر. لا اتصال حي أو تكلفة أو نشر أو دمج.
نجح 111 اختبارًا على SQLite مع 1117 تحققًا، وتأجل اختبارا MySQL. نجح فحص 126 ملف PHP وTypeScript وبناء Vite وتجربتا Chromium المعزولة وMock مع عامل فعلي. فشل [CI #13](https://github.com/mogahedadamy/mas-marketing-os/actions/runs/50749837666) بلا خطوات وrunner_id=0. السبب غير مثبت. استأنف بفحص MySQL 8.4 على عامل متاح، ثم تحقق من المزوّد وتطبيق LinkedIn بعد إذن حي منفصل. لا تدل الاختبارات التجريبية على قبول صلاحيات فعلية أو جودة النموذج.

## MVP-04 — D-015 في 2026-12-21
نُفذ التخطيط المحلي بأربع مهارات ومتابعات داخل المحادثة وملاحظة دائمة مشفرة. [التسليم والاختبارات والحدود](docs/MVP04.md). نجح 104 اختبارات و951 تحققًا وChromium، وتعطل CI #9 قبل أي خطوة. اختبارات MySQL الاثنان معلّقة. لا فهم دلالي عام أو نشر حي. استأنف من HEAD على codex/foundation-01 وارفع كل جزء مكتمل فورًا.

## سجل الدفعة السابقة D-013/D-014
آخر تحديث: 2026-12-21 (Africa/Khartoum).
الفرع: `codex/foundation-01`. المرحلة: FOUNDATION-01 / MVP-02–03، دفعة D-013/D-014. **تثبيت شخصي بمالك بشري واحد**، محرك وكالة نصي وتوجيه مقصد وذاكرة علامة وإعداد مزوّد وميزانية تقديرية، منفذة ومختبرة محليًا. ليس إصدار إنتاج؛ MySQL والتزامن الحقيقي وCI والمزود الحي والاستضافة غير مثبتة.

## ما تم
- D-011: Laravel 13.48.0/PHP 8.4 + React/TypeScript/Inertia + MySQL 8.4 LTS؛ Modular Monolith وDB queue.
- D-014: لا تسجيل عام ولا مستخدمين أو ملاك آخرين أو SaaS؛ أمر `mas:owner-create` يرفض حسابًا ثانيًا، قيد unique على owner_slot الافتراضي 1، الدخول والجلسة يتحققان من المالك الوحيد. Migration إضافية تحفظ المالك القائم وتتوقف إذا وجدت أكثر من سجل قديم دون حذف. استبقي دفاع الملكية الداخلي؛ الحسابات الاجتماعية/العلامات المستقبلية لا تعني مستخدمين إضافيين. لا reset عام أو حساب مدير منفصل.
- واجهة عربية chat-first متجاوبة، محادثات محفوظة، worker دائم وطابور؛ مسودة محددة النسخة وموافقة بشرية ونشر Mock محمي من التكرار.
- D-012: Laravel AI SDK v1.6.0، adapter OpenAI النصي الأول، Fake HTTP؛ CMO → Writer → Reviewer، مهارات AI 2.0.0 وMock 1.0.0 مثبتة. تحقق من شكل وحجم المخرجات، فصل HTTP عن المعاملة، claim/checkpoint ووقف الحالات غير المؤكدة بدل retry مدفوع. لا أدوات تنفيذ خارجية.
- D-013: `app/Modules/Intent` توجيه ثنائي اللغة محافظ (auto أو اختيار صريح للمحتوى/استراتيجية/حالة/استشارة)، توضيح عند اللبس، ردود محلية منفصلة وموسومة لا تحجز ميزانية أو ترسل HTTP؛ ليست محادثة LLM عامة. طلبات النشر/ربط/رد خارجي لا تنفذ.
- `app/Modules/BrandMemory` ملف مهني مشفر، تعديل بإصدار ولقطة مشفرة ثابتة للمهمة؛ مشاركة AI opt-in وتحقق الإذن قبل HTTP، إبطال الموافقة يوقف المهمة القديمة؛ لا ذاكرة المحادثة الكاملة أو seed تلقائية. الهوية المهنية للمؤسس مثال قابل للتحرير.
- `app/Modules/Providers` إعدادات المالك من الواجهة (المفتاح write-only مشفر)، model/limits/version مثبتة، stale-save guard وHMAC version للمهمة، خادم Mock افتراضي. حصة محاولات شهرية UTC وحجز تقديري بالدولار سنت/محاولة ودفتر محاولات وقفل المالك ومنع replay/تكرار dispatch. لا استرجاع حجز غير مؤكد. المبلغ تقديري لا يضمن سقف الفاتورة الحقيقية؛ لا أسعار مفترضة ولا تصالح فاتورة حي. Legacy env فقط بإذن وقيود صريحة ولا fallback.
- فصل وحدات Controllers/Intent/BrandMemory/Providers/AI/Orchestration/Workspace، وUI settings/intent/components/hooks. وفق mas-refactoring؛ أكبر ملفات PHP الإنتاجية 161 سطرًا وTS/TSX 118 سطرًا (لا تجاوز لعتبات المراجعة). لا دمج إلى main أو نشر إنتاجي.

## نتائج التحقق
| الفحص | النتيجة |
|---|---|
| PHP 8.4.27 + Composer 2.11.4، composer validate --strict | نجح |
| PHP lint | نجح (105 ملفات في الشجرة النهائية) |
| Laravel suite SQLite in-memory | **94 passed / 853 assertions؛ 2 skipped** خاصان بـ MySQL |
| اختبارات provider/pipeline/brand/adapter ضمن الإجمالي | 34 passed / 441 assertions؛ نقل SDK عبر Fake HTTP فقط، حصة/منع تكرار وفشل آمن ونسخة قديمة وإلغاء مشاركة |
| D-014 واختبارات الانحدار المتعلقة به ضمن الإجمالي | 64 passed / 525 assertions (متداخلة مع الإجمالي؛ لا تجمع العددين) |
| npm typecheck / npm build | نجح |
| Browser smoke | نجح Chromium على Laravel + DB SQLite دائم + worker فعلي: دخول، محادثة، status محلي، إعدادات الذاكرة والمزود وحفظها، مفتاح fixture دون كشف، سياق Mock، مسودة/موافقة/نشر Mock، 320/390px، logout/back |
| Browser AI fixture | نجح Chromium باعتراض HTTP محليًا: pinning/brand، وضع AI غير مكتمل ومسارات محلية، أخطاء وتطهير المفتاح، نتيجة وحصص تقديرية، 320/390، polling |
| Upgrade migration | نجح على نسخة D-012: تطابقت جميع القيم القديمة لسبعة جداول (1 owner/1 conversation/4 messages/2 runs/6 tasks/1 draft/1 publication)، canonical owner=1؛ القديم لا يكتسب تصريح تسعير AI جديد؛ لا سجل حجز. اختبار ترقية >1 owner يرفض دون حذف |
| Composer audit --locked وnpm audit --omit=dev | فحص التبعيات المقفلة قبل الدفعة: 0 advisories/ثغرات معروفة أبلغت عنها الأدوات؛ لم تتغير lockfiles؛ ليست ضمانًا أمنيًا |
| MySQL الفعلي | لم يُنفذ الاختبار؛ السابقة Oracle MySQL 8.4.13 initialize نجحت لكن منع AF_UNIX مع EPERM. أُعد اختبار عاملين لنفس المرحلة واختبار مهمتين لآخر حصة. SQLite لا يثبت InnoDB |
| GitHub Actions | آخر دليل سابق CI [#3](https://github.com/mogahedadamy/mas-marketing-os/actions/runs/50646073295) runner_id=0، بلا steps، سجل 404، السبب الجذري غير مثبت. CI [#4](https://github.com/mogahedadamy/mas-marketing-os/actions/runs/50730745789) لـ commit `f053f184` فشل قبل بدء الاختبارات: verify runner_id=0 وrunner_name فارغ وsteps=[]، 7 ثوانٍ، log 404 BlobNotFound. لا دليل على السبب الجذري أو أي نتيجة MySQL/CI |
| Docker/shared/VPS وAI حي/LinkedIn | لم تختبر ولم تنشر؛ لا مفاتيح حية أو استدعاء مدفوع أو حساب اجتماعي |

## الحدود والخطوة التالية
1. تحقق MySQL 8.4 على عامل CI أو جهاز مناسب، بما فيه تزامن الحصة وقفل المرحلة؛ لا اعتماد إنتاج دون الدليل.
2. أكمل تجربة محادثة الوكالة: فهم دلالي متقدم ومحادثة متخصصة وذاكرة تاريخ محدودة، تطوير بقية الأقسام والتعديل/الجدول وفق موافقة المالك.
3. LinkedIn الرسمي أولوية: تكامل OAuth/قدرات الحساب ثم الجدولة/kill switch وسجل الموافقات/الإحصاءات؛ إذا لا إذن رسمي استخدم مسودات وتدخل يدوي. لا scraping أو تحايل أو نشر دون إذن.
4. لا recovery آلي/جدولة تشغيلية خارجية بعد؛ `mas:recover-pending` استرداد يدوي مقيد. لا idempotency key لإعادة إرسال طلب المستخدم نفسه (إعادة تسليم job نفسها محمية).
5. راجع [AGENCY_CONTEXT](docs/AGENCY_CONTEXT.md) و[FOUNDATION_RUNBOOK](docs/FOUNDATION_RUNBOOK.md) و[HANDOFF](docs/HANDOFF.md) و[DECISIONS](docs/DECISIONS.md).

| المرحلة | الحالة |
|---|---|
| GOV-01 / DISC-01 | وثائق وتقنية معتمدة |
| FOUNDATION-01 | نجح محليًا؛ MySQL والاستضافة لم تثبت |
| REF-01 | تقسيم ومراجعة وفق Skill مستمران |
| MVP-01/02/03 | أساس شخصي وCMO/Writer/Reviewer وintent محلي/brand/provider وموافقة Mock، جاهزية محلية فقط |
| LI-01/LI-02/DEP-01 | لم يفعل OAuth أو نشر خارجي أو جدولة/استضافة إنتاجية |
