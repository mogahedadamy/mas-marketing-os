# الحالة الحالية — MAS Marketing OS

## 2026-12-21 — إعداد بيئة التطوير السحابية (`.agents/environment.json`)
أُضيف `.agents/environment.json` على فرع `chore/env-setup` (للتطوير والبيئات السحابية فقط، ليس إعداد إنتاج): يتحقق من توفر PHP 8.4+ ويثبّت static PHP 8.4.23 CLI في `~/.local/php84/bin` على `x86_64` عند غياب 8.4، ثم ينفذ `composer install` و`npm ci` و`npm run build`، وينشئ `.env` محليًا بـ SQLite (إن لم يكن موجودًا) مع `MAS_AI_DRIVER=mock` وتعطيل LinkedIn دون أسرار، ويولّد `APP_KEY` ويشغّل `migrate --force` لـ SQLite.
التحقق:
- `composer validate --strict`، `npm run typecheck`، `npm run build`، `php -l` (126 ملفًا): نجحت.
- SQLite in-memory: **111 passed / 1117 assertions، 2 skipped** (`MySqlConcurrentAiTest`).
- MySQL 8.4.13 عبر Docker: بدأ الخادم (`SELECT VERSION()` = `8.4.13`) ونجح **38 اختبارًا دون إخفاقات** قبل انتهاء المهلة الزمنية (~10 دقائق، بسبب إعادة الهجرات لكل اختبار)، ثم حُذفت الحاوية؛ لم يكتمل كامل الحزمة ولا `MySqlConcurrentAiTest`.
- تكرار أمر `install` من `.agents/environment.json` مرتين متتاليتين: نجح (exit 0 في المرتين).
- تنبيه: نسخة static PHP لا تتضمن امتداد `intl`؛ الإنتاج ما زال يتطلب PHP 8.4 فعليًا وMySQL 8.4 مُثبت الاختبار.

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
