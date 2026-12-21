# الحالة الحالية للمشروع

آخر تحديث: 2026-12-21 (Africa/Khartoum).
**D-014: منصة شخصية بمالك بشري واحد فقط.** لا تسجيل عام أو حسابات عملاء أو ملاك آخرون؛ الأقسام والمدراء وكلاء داخليون وليسوا مستخدمين. تظل الحسابات الاجتماعية والعلامات المتعددة تحت المالك.

## نقطة الاستئناف
- فرع التنفيذ: [codex/foundation-01](https://github.com/mogahedadamy/mas-marketing-os/tree/codex/foundation-01).
- commit الكود: [f053f184](https://github.com/mogahedadamy/mas-marketing-os/commit/f053f1841e226494d6aa8bc9aee443a67e602e7e)؛ تسليم موثق: [cad70492](https://github.com/mogahedadamy/mas-marketing-os/commit/cad704923ddb41539b8aa8121a974395171c4e58).
- راجع [PROJECT_STATE](https://github.com/mogahedadamy/mas-marketing-os/blob/codex/foundation-01/PROJECT_STATE.md)، [HANDOFF](https://github.com/mogahedadamy/mas-marketing-os/blob/codex/foundation-01/docs/HANDOFF.md)، [AGENCY_CONTEXT](https://github.com/mogahedadamy/mas-marketing-os/blob/codex/foundation-01/docs/AGENCY_CONTEXT.md) و[FOUNDATION_RUNBOOK](https://github.com/mogahedadamy/mas-marketing-os/blob/codex/foundation-01/docs/FOUNDATION_RUNBOOK.md). main مرجع وثائق الحوكمة فقط؛ لا تبدأ بإعادة تأسيس ولا تدمج أو تنشر دون إذن.

## المنجز
- FOUNDATION-01/MVP-02–03: Laravel 13/PHP 8.4 + React/TypeScript/Inertia + MySQL 8.4 LTS، Modular Monolith، DB queue، Skill refactoring وتوثيق الفرق.
- CMO/Writer/Reviewer وLaravel AI SDK v1.6.0 خلف gateway، OpenAI النصي الأول اختياري. لا تفعيل حي؛ Mock افتراضي.
- D-013: intent محلي محافظ (محتوى/استراتيجية/حالة/استشارة/توضيح)، ذاكرة علامة مشفرة بإصدار ولقطة ثابتة ومشاركة صريحة، إعداد مزود ومفتاح مشفر write-only، تثبيت الإعداد والحصة الشهرية/الحجز التقديري للمحاولات ومنع إعادة التنفيذ؛ لا LLM حواري عام أو ضمان سقف الفاتورة الحقيقية.
- D-014: منع إنشاء حساب ثانٍ عبر CLI وقيد فريد للمالك، تحقق login/session، ترقية غير مدمرة تقف إذا وجدت >1 سجلات قديمة. لا مستخدمين إضافيين؛ حفظ عزل الملكية دفاعيًا.
- **94 passed / 853 assertions** على SQLite، 2 skipped لـMySQL؛ PHP lint 105، Composer validate، npm typecheck/build، Chromium smoke حقيقي لـMock مع worker وحفظ إعدادات وتجربة AI fixture محلية، حفظ كل قيم 7 جداول قديمة عند الترقية.
- GitHub Actions [#4](https://github.com/mogahedadamy/mas-marketing-os/actions/runs/50730745789) فشل بلا runner أو خطوات (runner_id=0، steps=[]، سجل 404 BlobNotFound)، مثل السابق. السبب الجذري غير مثبت. MySQL 8.4 السابق initialize نجح، بدء الخادم تعذر AF_UNIX EPERM. لا اختبار MySQL/تزامن فعلي حتى الآن.
- لا مفتاح أو اتصال AI حي، لا OAuth/نشر أو تعليق/ربط أو استضافة إنتاجية ولا دمج كود إلى main.

## الاستئناف
1. إثبات MySQL 8.4 والتزامن والـCI على عامل متاح.
2. استكمال تجربة الوكالة المتخصصة والمحادثة الدلالية وذاكرة المحادثة، ثم التكامل الرسمي LinkedIn-first والجدولة والامتثال/الموافقات والتحليلات. أي نفقة أو ربط أو نشر حي يتطلب إذنًا مستقلًا.
