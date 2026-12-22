# سجل تسليم الوكلاء

يسجل CTO وكل مدير مخرجاته بعد انتهاء دورة أو توقف. يضاف آخر تسليم أعلى السجل. يجب أن يبقى PROJECT_STATE.md متوافقًا معه.

## 2026-12-22 — D-025، دمج جميع أعمال التطوير (D-023 + LI-03) والتحقق والدمج إلى `main` — AGY
- Merge `codex/li-03-linkedin` (`3b7abb2`) → `codex/foundation-01` (`5e54ec1`) مع دمج ميزتَي `MediaPreview`/معاينة LinkedIn والروابط مع استوديو البوستر والهاشتاجات في `DraftCard.tsx` (`192` سطرًا)، ومواءمة إعدادات الخادم (`2dc48a2`: `deploy/compose.prod.yaml`, `deploy/nginx.conf`, `deploy/Dockerfile.prod`).
- التحقق بعد الدمج: `php -l` (**210 ملفات**)، `DEPLOY_CONFIG_OK`، `npm run typecheck`/`build` (`2186` وحدة)، SQLite (**159 passed / 1555 assertions / 0 failed / 3 skipped**)، **MySQL 8.4.13** (**43/43 passed / 456 assertions / 0 failed / 0 skipped** عبر 11 ملف اختبار)، وChromium الأربعة (بما فيها `LI-03` صحة الاتصال + رفع PDF ومعاينته + `D-023`) على `320/390/1440px`.
- التحديث على السيرفر الحي بعد الدمج إلى `main`: `sudo bash /opt/mas-marketing-os/deploy/update-vps.sh` ثم اختياريًا `docker compose -f /opt/mas-marketing-os/deploy/compose.prod.yaml exec app php artisan mas:pilot-check --json`. تبقى مفاتيح التشغيل الحي مغلقة افتراضيًا في المستودع.

## 2026-12-22 — D-023، تشخيص الأخطاء الآمن وخزنة Token Router وتوزيع المودلات واستوديو البوسترات — AGY
- [دليل التفويض والبوسترات](DELEGATION_AND_POSTERS.md). الرفع الفوري على `codex/foundation-01` (بعد إعادة التأسيس النظيف فوق `01821a2` للحفاظ على `D-022 / LI-03` دون مساس): `12abcd9` (تصنيف `AiFailure`، `SafeExternalUrl`، `ProviderConnectionVault` مع `openai_compatible`/Token Router، `RoleModelRouter` لـ 6 أدوار، `OrchestratorDelegationController`، ترحيل `000012`، وتحديث `WorkspaceBackup`)، `6674707` (`MarketingCopyFormatter`، `LocalPosterRenderer`، `ImageGenerationGateway`، `PosterDesignerService`، `DraftPosterController` مع Sandbox CSP/`nosniff`)، `4b12759` (`ToastStack` كمصدر وحيد للإشعارات، `ConnectionVaultSection`، `DelegationMatrixSection`، `PosterDesignForm`، تحديث `SettingsDialog` و`DraftCard` و`Dashboard`، ومواءمة توقعي `503` في `AiPipelineWorkflowTest` و`ProviderBudgetTest`).
- التحقق الفعلي: `php -l` (**202 ملفًا**)، SQLite PHPUnit (**155 passed / 1508 assertions / 0 failed / 3 MySQL skipped**)، **MySQL 8.4.13** (**28 passed / 278 assertions / 0 failed / 0 skipped**)، `npm run typecheck` و`npm run build` (`vite` 2185 وحدة)، وChromium الأربعة (`ai_ui_smoke.py`، `smoke.py`، `li02_ui_smoke.py`، وفحص واجهة `D-023`) على `1440/390/320px` بصفر طلبات خارجية وصفر أخطاء صفحة.
- أحجام الكود (`mas-refactoring`): أكبر ملف PHP `ProviderModelDiscovery.php` (`349` سطرًا)، أكبر ملف TSX `DraftCard.tsx` (`187` سطرًا).
- **ملاحظة الدمج:** لم يُنفّذ دمج إلى `main` التزامًا بقيد `01821a2` (`D-022 / LI-03`). الخطوة التالية: موافقة المالك الصريحة للدمج إلى `main` (لتحديث الخادم بأمر `sudo bash /opt/mas-marketing-os/deploy/update-vps.sh`).

## 2026-12-22 — LI-03 • D-022 / D-024
نفّذ Codex المرحلة على `codex/li-03-linkedin` في عزلة. انتهى تكليف AGY بهذه المرحلة. [التسليم والأدلة والقيود](LI03_READINESS_AR.md). نجح 29 اختبارًا مركّزًا. لا دمج أو تفويض حي أو نشر.

## 2026-12-21 — استكمال MVP-04 وأدوات QA-01 وتوسّع EXP-01 — AGY (D-021)
- [دليل EXP-01 والأقسام السبعة](EXP01_AGENCY_AND_PLATFORMS.md). الرفع الفوري على `codex/foundation-01`: `6a1986c` (`DepartmentCatalog`, `CreativeBriefService`, `CommunityTriageService`, ترحيل `000010`)، `bc27f5c` (`BrandCatalog`, `PlatformRegistry` بـ 4 منصات رسمية، `PlatformAccountService`, `mas:pilot-check`, ترحيل `000011`, تحديث `WorkspaceBackup`)، `4d00df1` (واجهات `AgencyWorkbenchPanel`, `MultiBrandSection`, `PlatformsCatalogSection`, تحديث `DraftCard`, `DraftEditorForm`, `Sidebar`, `SystemReadinessCard`).
- التحقق: `php -l` (**187 ملفًا**)، SQLite **146 passed / 1446 assertions / 3 MySQL skipped**، MySQL **8.4.13** (**19 passed / 216 assertions** شاملة التزامن)، `typecheck`/`build`، وChromium الثلاثة على `1440/390/320px`.
- التحديث على السيرفر الحي: `sudo bash /opt/mas-marketing-os/deploy/update-vps.sh` ثم `docker compose -f /opt/mas-marketing-os/deploy/compose.prod.yaml exec app php artisan mas:pilot-check`.

## 2026-12-21 — تعدد مزوّدي AI واكتشاف النماذج التلقائي وإعادة تصميم الواجهة — AGY (D-020)
- الرفع الفوري على `codex/foundation-01`: `4ddb2f8` (`ProviderCatalog`, `ProviderModelDiscovery`, `SingleStepProviderFactory`, ترحيل `000009`, `POST /settings/provider/models`, `MultiProviderDiscoveryTest`)، ثم `09ac1de` (إعادة تصميم RTL كاملة مع `@fontsource/ibm-plex-sans-arabic` مدمج محليًا، `ModelPicker.tsx`, تحديث `ProviderSettings.tsx` و7 ملفات CSS).
- التحقق: `php -l` (**164 ملف PHP**)، PHPUnit SQLite (**140 passed / 1362 assertions / 3 MySQL skipped / 0 failed**)، `npm run typecheck`، `npm run build`، واختبارات Chromium الثلاثة (`ai_ui_smoke.py`, `smoke.py` بصفر طلبات خارجية، `li02_ui_smoke.py`) على `1440/390/320px` دون أخطاء أو خروج أفقي.
- التحديث على الخادم الحي (`agency.hesabaty.shop`): `sudo bash /opt/mas-marketing-os/deploy/update-vps.sh`. ولتفعيل التشغيل الحي لأي مفتاح مزوّد يُضبط `MAS_AI_DRIVER=ai` في `/opt/mas-marketing-os/.env` وتُعاد خدمات `app worker scheduler`.

## 2026-12-21 — QA-01 والتثبيت بأمر واحد والدمج إلى `main` — AGY (D-019)
- أُضيف `deploy/install-vps.sh` و`deploy/update-vps.sh` ومرحلة `web` في `deploy/Dockerfile.prod` مع `MAS_HTTP_BIND` في `deploy/compose.prod.yaml`.
- التحقق: `bash -n`، `compose.prod.yaml config -q`، بناء حاوية `web` + `nginx -t` + تحقق `manifest.json`، `composer validate --strict`، `npm run typecheck`/`build`، `php -l` (163 ملفًا)، SQLite **131 passed (1324 assertions)**، مع إثباتات MySQL 8.4.13 وChromium السابقة.
- تم دمج `codex/foundation-01` في `main` بموافقة المالك (D-019) دون `force-push`. راجع [دليل DEP-01](DEP01_DEPLOYMENT.md) لأمر التثبيت الفوري الواحد.

## 2026-12-21 — DEP-01 وأول نسخة قابلة للتشغيل — AGY (D-018)
- المرجع السابق: `fc846725adf22e4a269c2968180e693233f491c6` على `codex/foundation-01`. [دليل DEP-01](DEP01_DEPLOYMENT.md).
- الرفع الفوري على `codex/foundation-01`: `2233a46` (`SystemReadiness`, `WorkspaceBackup`, `mas:doctor`, `mas:backup`, `mas:restore`, `/health`, `/system/readiness`, `deploy/*`), `15b3a4f` (`CalendarPanel`, `SystemReadinessCard`, تحديث `li02_ui_smoke.py`).
- الأدلة: SQLite **131 passed (1324 assertions)**؛ MySQL 8.4.13 (`OperationsAndBackupTest` + `MySqlConcurrent*` = **7 passed / 94 assertions** فوق إثبات الحزمة الكاملة السابقة 130/1336)؛ `php -l` (163 ملفًا)؛ `npm run typecheck`/`build`؛ Chromium (`smoke.py`, `ai_ui_smoke.py`, `li02_ui_smoke.py` على `1440/390/320px`)؛ `compose.prod.yaml config -q` و`build-shared-bundle.sh` نجحا. `Dockerfile.prod` تعثر في بيئة الصندوق فقط عند تحميل Composer بسبب شهادة الوكيل المحلي.
- الخطوة التالية: اختبار التشغيل على خادم المالك (VPS أو استضافة مشتركة متوافقة) أو الانتقال إلى **QA-01 / التجربة الحية المقيدة** لمزود AI وLinkedIn عند منح إذن حي مستقل، أو دمج `codex/foundation-01` إلى `main` عند اعتماد المالك.

## 2026-12-21 — LI-02 وإغلاق فجوة MySQL 8.4 — AGY (D-017)
- المرجع المستلم: `69262f4d5198efff70eb539960437b585ee578cc` على `codex/foundation-01`. [دليل LI-02](LI02_PUBLISHING.md).
- الرفع الفوري على `codex/foundation-01`: `a9abeb8` (مفتاح الإيقاف العام، مصفوفة صلاحيات LinkedIn، سجل التدقيق الخالي من الأسرار)، `6a729c1` (ترحيل `000008`، إصدارات المسودات، ربط الموافقة بالنسخة والوجهة والموعد، الجدولة ومنع التكرار و`idempotency_key`، سياسة المواعيد الفائتة، محول LinkedIn الرسمي `/rest/posts` وتصنيف `401/403/429/5xx/timeout/3xx` وحراسة `claim_token`، أساس التحليلات، واختبار تزامن النشر MySQL)، `e6eb552` (الواجهة المتجاوبة RTL و`li02_ui_smoke.py`).
- نتائج التحقق:
  - MySQL 8.4.13 (Docker `mas_foundation_test` / `mas_ci` على loopback، `SELECT VERSION()` = `8.4.13`): **130 passed (1336 assertions)، 0 failed، 0 skipped** — اجتاز اختبارا تزامن AI واختبار تزامن النشر بنجاح.
  - SQLite in-memory: **127 passed (1283 assertions)، 3 skipped** (اختبارات MySQL الثلاثة فقط).
  - `composer validate --strict`، `php -l` (156 ملفًا)، `npm run typecheck`، `npm run build`، وChromium (`smoke.py`, `ai_ui_smoke.py`, `li02_ui_smoke.py`) على `1440/390/320px`: نجحت جميعًا دون أخطاء أو خروج أفقي.
  - GitHub Actions: التشغيل [50761148544](https://github.com/mogahedadamy/mas-marketing-os/actions/runs/50761148544) انتهى بـ `runner_id: 0`, `steps: 0` (6 ثوانٍ)، و`billing/actions` يعيد 403 لتوكن التكامل؛ يلزم تحقق المالك من إعدادات/رصيد Actions في GitHub.
- القيود والخطوة التالية: لم يُفعّل أي مفتاح أو حساب حقيقي أو نشر خارجي أو دمج إلى `main`. الخطوة التالية: التحقق من عائق GitHub Actions من حساب المالك، ثم اعتماد المالك للانتقال إلى **DEP-01** (اختبار استضافة فعلية ونسخ احتياطي واستعادة) أو **LI-01/LI-02 Live Pilot** بعد إذن حي مستقل.

## D-017 — تسليم التطوير إلى AGY
[تعليمات الاستلام والتنفيذ](AGY_HANDOFF_AR.md). مرجع D-016 السابق هو `0d37c8c3ec2c186737e0d8d23aa635c6386877a1`. ابدأ من أحدث HEAD للفرع codex/foundation-01. هذا تحديث وثائقي فقط. لم يؤكد AGY الاستلام ولم تبدأ LI-02 ضمن هذا التحديث. لا تغيير في نتائج D-016 أو صلاحيات التشغيل.

## 2026-12-21 — D-016، الحوار وتجهيز LI-01
[دليل التشغيل والخصوصية](DIALOGUE_LINKEDIN.md). رفع فوري لفرع codex/foundation-01. واجهة الحوار b3a12715، محرك الحوار 2d521c41، هوية LinkedIn وإعداداتها 4ded1e5c، تصحيح رسائل الربط 59e2f963. موافقة لكل رسالة وسياق محدود، هوية فقط دون نشر. لا اتصال حي أو تكلفة أو نشر أو دمج.
نجح 111 اختبارًا على SQLite مع 1117 تحققًا، وتأجل اختبارا MySQL. نجح فحص 126 ملف PHP وTypeScript وبناء Vite وتجربتا Chromium المعزولة وMock مع عامل فعلي. فشل [CI #13](https://github.com/mogahedadamy/mas-marketing-os/actions/runs/50749837666) بلا خطوات وrunner_id=0. السبب غير مثبت. استأنف بفحص MySQL 8.4 على عامل متاح، ثم تحقق من المزوّد وتطبيق LinkedIn بعد إذن حي منفصل. لا تدل الاختبارات التجريبية على قبول صلاحيات فعلية أو جودة النموذج.

## 2026-12-21 — MVP-04 / D-015
[ملف التسليم](MVP04.md) يوثق التغييرات المرفوعة فورًا وآخر اختبار 5a5d1007. 104 ناجحة و951 تحققًا، 2 مؤجلان. التوجيه والتفويض بقواعد محلية. أعد فحص MySQL على عامل متاح ثم استكمل الفهم الدلالي والتكامل الرسمي ضمن التفويض. لم تُربط حسابات ولم تُنفق رسوم.

## 2026-12-21 — D-013/D-014 — CTO (تسليم تنفيذ محلي)
- قرار المالك: منصة شخصية بمالك واحد فقط، لا SaaS ولا تسجيل عام أو عملاء؛ الفرق والمدراء وكلاء داخل النظام. قيد قاعدة البيانات + CLI + دخول + middleware؛ ترقية إضافية تحفظ حسابًا قائمًا وترفض أكثر من سجل قديم دون حذف؛ لا إعادة تهيئة/تسجيل ثانٍ. البيانات العائدة للعلامات والحسابات الاجتماعية تظل تحت حساب المالك.
- منجزات الدفعة: توجيه قصد ثنائي اللغة محافظ (ردود محلية للاستراتيجية/الاستشارة/الحالة أو طلب توضيح؛ محتوى فقط إلى المسار النصي)، ذاكرة علامة مشفرة ولقطة ثابتة وموافقة مشاركة صريحة وإبطال consent، إعداد شخصي لمزود OpenAI الأول عبر نموذج آمن write-only + pinning والحصة الشهرية وحجز تقديري محافظ لكل محاولة، فصل حجز/dispatch/HTTP؛ Mock افتراضي. لا مزود حي أو نشر حقيقي أو تفويض خارجي. لا تعتبر التكلفة التقديرية فاتورة حقيقية.
- الملفات: Modules/Intent, BrandMemory, Providers, Workspace, Orchestration/AI, AI؛ migrations 2026_12_20_000003/000004 و2026_12_21_000001؛ EnsureInstallationOwner، CreateOwner، واجهة settings وIntentPicker. راجع AGENCY_CONTEXT.md وFOUNDATION_RUNBOOK.
- QA النهائي: PHP 8.4.27 / Composer validate، PHP lint 105، SQLite **94 passed/853 assertions، 2 skipped** خاصان بـ MySQL، npm typecheck/build، Chromium حقيقي Mock مع worker وfixture AI اعتراضية، ترقية قاعدة D-012 دون تغيير أي سجل قديم. منفذو فرق المنصة/الواجهة/الخلفية/المصادقة تقاسموا المسؤوليات؛ أكبر PHP إنتاجي 161 سطرًا وTS/TSX 118. lockfiles لم تتغير؛ audits السابقة دون advisories معلنة.
- MySQL 8.4 وCI لم يثبتا؛ لا نتيجة تشغيل فعلية لتنافس عاملين أو مهمتين على آخر حصة. استأنف على فرع codex/foundation-01 من HEAD الموثق في GitHub، لا تبدأ من main الوثائقي ولا من SHA متخيل. الخطوة التالية: حل MySQL/runner ثم تكامل LinkedIn الرسمي والجدولة والموافقة والإحصاءات؛ استكمال المحادثة الدلالية والفرق. لا ربط أو إنفاق أو نشر قبل موافقة مستقلة.
- الكود المثبت: `f053f1841e226494d6aa8bc9aee443a67e602e7e` (176 ملفًا؛ تطابق كل SHA/mode مع الشجرة المرفوعة). CI [#4](https://github.com/mogahedadamy/mas-marketing-os/actions/runs/50730745789) verify فشل خلال 7 ثوانٍ؛ runner_id=0 وrunner_name فارغ وsteps=[]، سجل 404 BlobNotFound. لم تنفذ خطوات الاختبار ولم يثبت سبب عدم إسناد runner. لا دمج أو نشر إنتاجي.

## 2026-12-20 — D-013 — CTO (بدء دفعة)
- وافق المالك على توجيه المقصد، ذاكرة العلامة، وإدارة المزود والميزانية. استعيد فرع التطوير من GitHub وتحققت بصمات جميع 139 ملفًا؛ كود التطوير والتوثيق مرجع الحقيقة.
- فرق Intent/Brand/Provider/Frontend/Platform/QA تعمل وفق mas-refactoring. لا ربط منصات أو حسابات حقيقية أو أي استدعاء مدفوع.
- القبول: توجيه محافظ، عزل الملكية، ذاكرة ثابتة وموافقة مشاركة، مفاتيح محمية/حصة محاولات شهرية، فحوص آلية؛ MySQL السابق غير مثبت.

## 2026-12-20 — D-012 / MVP-02 — CTO، تسليم تنفيذي
- الفرع: `codex/foundation-01`. فرق Backend، Frontend، Platform، QA/Engineering/Security وRefactoring تعاونت بمخرجات ومراجعة مستقلة؛ قيود العمل D-012 وMAS Refactoring Skill.
- التغيير: SDK Laravel AI v1.6.0 وGateway نصي OpenAI أولي (المزود والنموذج الحيان لم يُعتمدا)، مهارات 2.0.0، queued→claim→HTTP خارج المعاملة→fenced checkpoint→stage جديد، ثلاثة أدوار، draft مرتبط بالنص المراجع، approval gate الأصلي ونشر Mock فقط. الأدوار الحالية لا تملك أدوات اجتماعية أو حسابات.
- ملفات مهمة: `app/Modules/AI/`، `app/Modules/Orchestration/AI/`، `app/Modules/Skills/AiSkills.php`، `config/mas_ai.php` وmigration 2026_12_20_000002؛ UI ExecutionMode/RunTaskGroup/ChatComposer. تشغيل `mas:recover-pending --age=5` يعالج queued ويوقف expired AI دون إعادة مكالمة مجهولة.
- الاختبارات الفعلية: Composer validate/audit وPHP lint (76 ملفًا)، 35 passed/433 assertions (SQLite، 19 AI جديدة + 16 انحدار) و1 skipped MySQL، npm typecheck/build/audit نجح؛ browser smoke حقيقي في Mock عبر DB SQLite دائم + worker؛ AI UI fixture في Chromium 320/390؛ ترقية نسخة DB اختبارية قديمة حافظت على السجلات. لا اتصال بمزوّد حي أو LinkedIn.
- قاعدة MySQL: Oracle 8.4.13 official binary + SHA256، initialize نجح، بدء الخادم تعذر بسبب EPERM لإنشاء AF_UNIX؛ لم يتم التحايل. CI السابق runner_id 0 / لا خطوات، سجل 404، السبب الجذري غير معروف. `tests/Feature/MySqlConcurrentAiTest.php` وhelper يختبران تنافس عمليتي PHP في كل مرحلة بواسطة Provider Fake، لا يعدان نتيجة ناجحة حتى ينفذا على MySQL 8.4.
- معايير الجودة: gateway بلا redirects/retries/tools، fixed HTTPS، max tokens/timeout، رفض invalid output / secret echo، رسائل أخطاء ثابتة؛ فحص الأمان المستقل أصلح binding النص المراجع وحالات 3xx وتسرّب المفتاح، لا P1 في النطاق النصي المفحوص. لا budget/intent routing/brand memory أو recovery آلي؛ لا اعتماد للإنتاج.
- الوثائق: docs/AI_ORCHESTRATION.md وdocs/FOUNDATION_RUNBOOK.md، PROJECT_STATE.md. اضبط Mock افتراضيًا. الخطوة التالية: إثبات MySQL وCI، توجيه مقصد وذاكرة علامة وإدارة ميزانية المزوّد؛ الاعتماد الحي والتكامل الرسمي يتطلبان إذن المالك.
- بعد الرفع: CI #3 [50646073295](https://github.com/mogahedadamy/mas-marketing-os/actions/runs/50646073295) للـcommit `be160f85` فشل أيضًا قبل تنفيذ الاختبارات: job `verify` انتهى خلال 8 ثوانٍ، runner_id=0 وrunner_name فارغ وsteps=[]، سجل 404 BlobNotFound. لم يعمل Runner ولا يوجد سبب جذري مثبت؛ لا نتيجة MySQL/CI.
- المرجع: التزم بآخر HEAD الموثق في الفرع عبر Git؛ لا تُخمّن SHA ذاتي.

## 2026-12-20 — D-012 — CTO
- وافق المالك على الخطوة التالية: تحقق MySQL ثم AI Orchestration Engine.
- تكليف فرق المنصة والباك إند والواجهة والهندسة والأمن؛ تطوير على الفرع الحالي المحدد. يظل Mock افتراضيًا؛ لا مفاتيح حية أو اتصالات اجتماعية أو نفقات بلا موافقة.
- معايير القبول: مسار CMO/Writer/Reviewer حقيقي عبر Gateway مضبوط، تثبيت mode/provider/model والمهارة، استئناف آمن، اختبار أخطاء، المحافظة على بوابة الموافقة؛ سجل فحوص فعلي.

## 2026-12-20 — FOUNDATION-01 — تنفيذ PoC ومراجعة CTO
- الفرع: `codex/foundation-01`. ارجع إلى commit الذي أضاف هذه الوثائق عبر git log؛ لا تضع SHA ذاتي مخترع.
- الفرق: Platform (Laravel/Inertia/config/CI)، Backend (محادثات/مهام/Skills/approval/mock)، Frontend (RTL responsive chat)، QA/Security مستقل، وCTO دمج واختبار.
- بُنيت الحزمة المعتمدة، وأضيفت ملفات composer.lock وpackage-lock.json من تثبيت فعلي. مراجعة Refactoring: وحدات متخصصة وأكبر ملف إنتاجي قرابة 106 أسطر؛ اختبار Workflow تجميعي أطول لضرورة السيناريوهات.
- استُعيدت إمكانية الاختبار محليًا عبر PHP 8.4.27 محمول من Debian بحزم تحقّق hash وComposer 2.11.4 موثق checksum خارج المشروع، وChromium headless مخصص للاختبار.
- SQLite: `php artisan test` = 16 passed/224 assertions؛ PHP lint وComposer validate وtypecheck وbuild ناجحة. فحص database guard سلبي نجح؛ browser smoke نجح (script tests/Browser/smoke.py) على SQLite دائم وworker مستقل. فحص Composer audit وnpm audit production dependencies = لا advisories معلنة. ليست ضمانًا أمنيًا.
- إصلاحات مستقلة: encrypted Inertia history، clearHistory، no-store؛ حماية اختبارات migrate:fresh من DB غير مخصصة، مراجعة revision، حماية image context من ملفات DB والأصول الخاصة، state عند التنقل السريع.
- الحدود: CMO والكتابة والمراجعة محاكاة؛ ليس هناك AI SDK فعلي أو OAuth/نشر حقيقي أو analytics. جدولة due-time / kill switch عام / MySQL concurrency وshared/VPS/Docker غير متحققة. اختبار MySQL CI غير مثبت؛ لا دمج/إطلاق دون إذن.
- مخرجات CI بعد الرفع: CI #1 [50619533910](https://github.com/mogahedadamy/mas-marketing-os/actions/runs/50619533910) (`c0064728`) فشل دون jobs. CI #2 [50619640241](https://github.com/mogahedadamy/mas-marketing-os/actions/runs/50619640241) (`a9d5be89`، منفذ MySQL صريح 3307) فشل؛ job `verify` موجود دون steps مرئية، وطلب السجل يعيد 404 BlobNotFound. لا دليل على تنفيذ اختبارات MySQL، ولا سبب جذري مثبت. يلزم runner صالح وسجل فعلي قبل قبول المرحلة.
- الخطوة التالية: معالجة عائق CI أو توفير MySQL 8.4 مستقل، اختبار MySQL والتزامن، ثم إكمال ProviderGateway والجدولة الفعلية والقدرات الرسمية.
- طريقة التشغيل: docs/FOUNDATION_RUNBOOK.md.

## 2026-12-20 — D-011 / FOUNDATION-01 — CTO
- وافق المالك على التقنية والتوصية؛ تم تسجيل اعتماد الحزمة كهدف التنفيذ مع PoC إلزامي.
- قرر CTO عزل أول دفعة في فرع `codex/foundation-01`، وعدم دمجها أو نشرها قبل التحقق.
- تكليف فرق المنصة، الباك إند ومحركات الوكالة، والواجهة بإنتاج أول مسار داخلي mock؛ لا OAuth حقيقي أو نشر خارجي.
- البيئة الحالية: Node موجود؛ PHP وComposer وMySQL غير متاحين. لا ندّعي اختبارًا محليًا للتطبيق؛ ستضاف CI ويُسجل ما تحقق حقيقة.
- التالي: تنفيذ الدفعة، مراجعة الجودة، رفع إلى الفرع، الحصول على نتائج تحقّق.

## 2026-12-20 — DISC-01 — CTO (توصية التقنية)
- طلب المالك مقارنة التقنية وتفسير اختيارها واستبعاد البدائل.
- وثقت ADR-0001 في docs/adr/0001-proposed-technology-stack.md، بعد مراجعة الوثائق الرسمية. الخيار الموصى به Laravel 13/PHP 8.4 + React/TypeScript/Inertia + MySQL 8.4 LTS؛ Laravel AI SDK خلف gateway وOrchestrator مخصص، DB queue، Redis/Docker اختياريان.
- الحالة: مقترح للموافقة، ولم تُثبت الحزمة أو يُشغّل PoC أو أي اختبار. لا قرار نهائي ولا تغيير تشغيلي.
- التالي: اعتماد المالك للمرشح، ثم تهيئة المشروع وإثبات مسار mock كامل، اختبار البيئة والاستضافة وتوثيق النتيجة.
 
## 2026-12-20 — REF-01 — CTO (تأسيس جودة الكود)
- طلب المالك مراجعة Refactoring team skill وتقسيم المكونات. كانت قاعدة الفصل العامة موجودة؛ أضيف دور فريق/مدير مستقل ومهارة المشروع المخصصة.
- تمت إضافة .agents/skills/mas-refactoring/SKILL.md، وربطها بـ AGENTS.md وREADME، وتحديث المعمارية والفرق والقرارات وخارطة الطريق والحالة.
- أحجام الملفات/الدوال الموضوعة هي نقاط مراجعة مرنة اقترحها CTO؛ تحديد CI/lint الفعلي بعد اعتماد التقنية.
- لا يوجد كود مشروع لإعادة هيكلته أو اختبارات برمجية منفذة؛ تم توثيق الإجراء فقط.
- الخطوة: DISC-01 كما سبق؛ الالتزام بالمهارة والمراجعة من أول دفعة برمجية.

## 2026-12-20 — GOV-01 — CTO (تأسيس)
- السياق: المالك أراد وكالة تسويق AI كاملة بواجهة دردشة، مدراء وأقسام، LinkedIn أولًا، وتيرة أصيلة وتدخل بشري.
- طلب إضافي: تشكيل فرق تطوير ومدراء، وموقع سهل الاستخدام سهل الاستضافة والنقل، بما في ذلك VPS والاستضافة المشتركة المتوافقة.
- مستندات المشروع في هذا المستودع؛ سجل القرارات يميز متطلبات المالك عن المقترحات.
- نقطة البداية: المستودع خاص وكان فارغًا، الفرع `main`.
- عمل هذه الدورة: تأسيس وثائق المشروع وإدارة الفرق، وإتمام مراجعات مدير الهندسة، مدير المنتج وتجربة المستخدم، ومدير التكاملات والأمن والجودة. التوصيات محفوظة في ENGINEERING_TEAMS.md وDEPLOYMENT.md وUX.md وPLATFORM_COMPLIANCE.md. لا كود تنفيذي أو اختبارات تطبيق أو ربط منصات.
- قيود: صلاحيات LinkedIn الفعلية غير متحققة؛ التقنية النهائية والاستضافة والميزانية لم تعتمد.
- الخطوة القادمة: اتخاذ قرار DISC-01 بشأن النطاق والتقنية والاستضافة، ثم بدء أول مسار قابل للاستخدام.
- مرجع Git: اطلع على commit المحيط بهذا الملف عبر `git log -1 -- docs/HANDOFF.md`؛ لا تكتب SHA متخيلًا داخل commit نفسه.

## قالب التسليم لكل دورة جديدة
- التاريخ والوقت / الوكيل / الفريق:
- المهمة وقرارها المرجعي:
- الفرع، commit أو PR (بعد التحقق):
- ما تم ولم يتم:
- مسارات الملفات/مكونات النظام:
- الاختبارات المنفذة: الأوامر، النتائج، حالات لم تختبر:
- التغييرات على المعمارية/القرارات:
- المخاطر/العوائق/اعتمادات لازمة:
- نقطة الاستئناف المحددة وخطوة العمل التالية:
