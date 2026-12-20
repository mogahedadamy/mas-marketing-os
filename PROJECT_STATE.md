# الحالة الحالية — MAS Marketing OS

آخر تحديث: 2026-12-20 (Africa/Khartoum).
المرحلة: FOUNDATION-01 — أساس تطبيقي Mock منفذ ومجرب محليًا على فرع `codex/foundation-01`؛ ليس إصدار إنتاجي.

## دورة العمل الجديدة — D-012
وافق المالك على استكمال تحقق MySQL ثم بناء محرك تنسيق الوكلاء الفعلي (MVP-02). العمل جارٍ؛ القبول مرتبط باختبارات MySQL وProvider Gateway وهمي/بدون مفتاح حي، عزل الاستدعاء عن المعاملات، تثبيت نموذج ومهارة كل مهمة، وموافقة بشرية. لا نشر أو ربط اجتماعي ولا إنفاق API دون تفويض منفصل.

## القرارات والتوثيق
- الحزمة التقنية المعتمدة في D-011/ADR-0001: Laravel 13 + PHP 8.4 + React/TypeScript/Inertia + MySQL 8.4 LTS؛ Modular Monolith.
- رئيس المشروع CTO، فرق تطوير وRefactoring Skill وAGENTS لضمان استمرارية المشروع.
- تفاصيل التشغيل في [FOUNDATION_RUNBOOK](docs/FOUNDATION_RUNBOOK.md). الفرع الرئيسي تستقر فيه وثائق الاعتماد، لا يُدمج كود التجربة حتى استكمال معايير القبول.

## ما تم تنفيذه
- Laravel 13.48.0 وInertia 3.8.0 والواجهة React/TypeScript، تثبيت الحزم وlockfiles الفعلية، بناء Vite.
- تسجيل دخول مالك عبر session/CSRF وإنشاء حساب CLI بلا حساب افتراضي أو تسجيل عام.
- محادثات معزولة لكل مالك، فريق CMO والكاتب والمراجع بمحاكاة حتمية عبر DB queue، Skills Catalog مع إصدار ومهارات ثابتة لكل مهمة.
- مسودات LinkedIn تجريبية، موافقة/رفض مرتبطان بالrevision وfingerprint، mock publication محلية، منع التكرار في الطلب والتسليم واستعادة المهام المتعثرة صراحة.
- واجهة عربية chat-first متجاوبة مع متابعة المهام والموافقات، حالة mock صريحة؛ منع إرسال الرسالة أثناء انتقال المحادثة.
- مراجعة مستقلة وإصلاح خصوصية سجل Inertia (تشفير/مسح عند تبديل الجلسة، no-store، تعطيل DevTools)، وحارس منع DatabaseMigrations على قواعد غير مخصصة للاختبار.
- إعداد CI على MySQL، ودليل التشغيل وحزمة Compose محلية غير إنتاجية؛ لم تجر تجربة Docker أو shared hosting.

## نتائج فعلية (بيئة العمل)
| الفحص | النتيجة |
|---|---|
| PHP 8.4.27 وComposer 2.11.4 | تشغيل وتثبيت تبعيات Laravel بنجاح؛ lockfile فعلي |
| Composer validate --strict | نجح |
| PHP syntax lint | نجح |
| npm install / lockfile | نجح |
| npm run typecheck | نجح |
| npm run build | نجح |
| Laravel Feature tests (SQLite in-memory) | 16 passed، 224 assertions |
| اختبار قاعدة بيانات غير مسموحة | رفض المهاجرة قبل إنشاء DB |
| Browser smoke محلي عبر Chromium، DB SQLite دائم وعامل حقيقي | نجح: login، فصل المحادثات، تنفيذ queue، موافقة، mock publish، mobile menu، logout/back |
| Composer audit --locked / npm audit --omit=dev | لا advisories أو ثغرات معروفة أبلغت عنها الأدوات وقت الفحص |
| MySQL 8.4 / CI | CI #1 [50619533910](https://github.com/mogahedadamy/mas-marketing-os/actions/runs/50619533910) (`c0064728`) فشل دون jobs. CI #2 [50619640241](https://github.com/mogahedadamy/mas-marketing-os/actions/runs/50619640241) (`a9d5be89`، منفذ MySQL صريح 3307) فشل؛ job `verify` موجود دون steps مرئية، وطلب السجل يعيد 404 BlobNotFound. لا دليل على تنفيذ اختبارات MySQL، ولا سبب جذري مثبت. يلزم runner صالح وسجل فعلي قبل قبول المرحلة. |
| Docker / shared hosting / VPS | غير منفذ وغير متحقق |

## ما لم يتم — مخاطر وحدود واضحة
- محاكاة CMO/الكاتب/المراجع deterministic وليست AI حقيقية؛ Laravel AI SDK، Provider Gateway والتكاملات ومفاتيح API لم تُركب في هذه الدفعة.
- لا يوجد OAuth أو حساب LinkedIn فعلي أو نشر/تعليق خارجي أو تحليلات حية، ولا تفويض بذلك.
- المحاكاة تعمل كتسليم فوري إلى queue، لا اختيار وقت نشر مستقبلي؛ جدولة فعلية ذات due time والقيود المتقدمة وkill switch العام مطلوبة في LI-02.
- اختبارات SQLite لا تثبت قفل الصفوف والتزامن الحقيقي على MySQL؛ يلزم MySQL CI وتجارب concurrent workers. استعادة المهام صريحة وليست استعادة تلقائية مجدولة. عدم وجود idempotency key لطلبات الرسائل نفسها يظل دينًا تقنيًا؛ كل رسالة مستقلة، بينما إعادة تسليم نفس job أو محاكاة نشر من نفس draft محمية.
- لا اختبار production deployment أو SSR أو تحميل كثيف؛ لا يتم تعيين حالة completed للإطلاق.

## الخطوة التالية
1. معالجة عائق GitHub Actions (لا خطوات مرئية أو سجل متاح)، أو توفير MySQL 8.4 فعلي محليًا؛ ثم تشغيل اختبارات MySQL والتزامن.
2. اعتماد مسار النشر التجريبي ثم بناء ProviderGateway وCMO الذكي وSkills المتخصصة الحقيقية والموافقة بحسب الإذن.
3. تنفيذ موعد الجدولة الفعلي، سياسات إيقاف العمليات، وربط LinkedIn رسميًا فقط بعد موافقة المالك.
4. تحديث سجل القرارات والحالة والتسليم بعد كل دورة؛ لا إعادة تطوير دون حاجة.

| المرحلة | الحالة |
|---|---|
| GOV-01 وDISC-01 (D-011) | التوثيق والتقنية معتمدان |
| FOUNDATION-01 | مسار mock نجح محليًا؛ MySQL/CI والنشر الفعلي غير مثبتين |
| REF-01 | تقسيم ومراجعة الجودة طبقا، CI مهيأ، فحص تعقيد آلي لاحقًا |
| MVP-02 | الوكلاء والمهارات في Mock؛ الذكاء الحقيقي لاحق |
| LI-01 وLI-02 | لم يبدأ ربط رسمي/جدولة خارجية |
| DEP-01 | Runbook/Compose أولي؛ اختبار الاستضافات مفتوح |
