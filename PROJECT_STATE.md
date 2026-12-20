# الحالة الحالية — MAS Marketing OS

آخر تحديث: 2026-12-20 (Africa/Khartoum).
الفرع: `codex/foundation-01`. المرحلة: FOUNDATION-01 / MVP-02 (D-012): المسار النصي الأول لمحرك الوكالة منفذ ومختبر محليًا عبر Fake HTTP. ليس إصدار إنتاج؛ MySQL الحي/التزامن والمزوّد الحي والاستضافة غير مثبتة.

## ما تم
- D-011: Laravel 13.48.0/PHP 8.4 + React/TypeScript/Inertia + MySQL 8.4 LTS؛ Modular Monolith وDB queue. D-012: وافق المالك على إعادة التحقق MySQL ثم محرك AI Orchestration.
- تسجيل دخول المالك الآمن، محادثات معزولة وواجهة عربية متجاوبة، طابور دائم وموافقة نسخة المسودة وMock publishing محمية من التكرار.
- SDK فعلي `laravel/ai` v1.6.0 مع composer.lock؛ ProviderGateway نصي وadapter OpenAI أولي اختياري؛ لا نموذج افتراضي ولا اعتماد لمزوّد حي أو ميزانية. عدم تفعيل أي مفتاح أو استهلاك خارجي؛ Mock افتراضي.
- CMO → Writer → Reviewer: مراحل مستقلة وإصدارات Skills 2.0.0 للـAI، إصدارات Mock 1.0.0 محفوظة. المهمة تثبت النمط/المزوّد/النموذج المطلوب، والنتيجة تُتحقق بنوع وحجم ومخطط ثابت، ولا أدوات/تنفيذ خارجي.
- فصل طلب HTTP عن المعاملة، claim fenced/checkpoint لكل مرحلة، إيقاف آمن لحالة غير مؤكدة، لا retry مدفوع تلقائيًا، واسترداد صريح للمرحلة queued التي لم تصل لطابور التنفيذ. المراجعة تربط نص المسودة الذي راجعه المراجع؛ رفض المراجع لا يولد مسودة للموافقة.
- Dashboard يعرض وضع التشغيل ونتائج الأدوار ومصدر كل مسودة، مع رفض الإرسال عند إعداد غير مكتمل/تغيّر إعداد، وإفصاح عن معالجة النص بواسطة مزوّد AI عند تفعيله مستقبلًا.
- Migration إضافية للـprovenance وclaim وcheckpoint output؛ لا تعديل للمهاجرة الأصلية. Refactoring ومراجعة مستقلة من فريق الجودة/الأمن. الملفات الإنتاجية متخصصة؛ أكبر ملف PHP إنتاجي 161 سطرًا تقريبًا، وتجربة الاختبارات أطول لسيناريوهاتها.
- Workflow CI يثبت lockfiles، يدعم التشغيل اليدوي، يفحص نسخة MySQL 8.4 ويدير SQLite/MySQL. اختبار تنافس عملي مجهز لعاملين مستقلين (Provider Fake).

## نتائج الاختبارات الفعلية
| الفحص | النتيجة |
|---|---|
| PHP 8.4.27، Composer 2.11.4، Composer validate --strict | نجح |
| PHP lint | 76 ملفًا، نجح |
| Laravel suite (SQLite in-memory) | 35 passed (433 assertions)، 1 skipped خاص بـMySQL |
| اختبارات AI/Gateway ضمن الإجمالي | 19 passed/209 assertions، نقل HTTP fake للـSDK؛ اختبار طلبات 3 مراحل، pinning، الأذونات، عزل السياق، مخرجات غير صحيحة، 307/503/انقطاع، منع التكرار والفشل الآمن، استرداد وفصل المعاملة وتثبيت نص المراجعة |
| npm typecheck / npm build | نجح |
| Browser smoke (Laravel + DB SQLite دائم + worker فعلي، وضع Mock) | نجح: الدخول، عزل المحادثة، queue، موافقة ونشر Mock، الهاتف، logout/back |
| Browser AI UI fixture (Chromium؛ اعتراض جميع الطلبات) | نجح: provenance، إعداد ناقص/قديم، الإفصاح، الفشل، non-polling بعد التوقف، الموافقة، 320/390px |
| Upgrade migration على نسخة من بيانات اختبار قديمة | نجح: أعداد جميع السجلات محفوظة وold runs بقيت Mock |
| Composer audit --locked وnpm audit --omit=dev | لا advisories/ثغرات معروفة أبلغت عنها الأدوات وقت الفحص؛ ليس ضمانًا أمنيًا |
| MySQL 8.4.13 | حزم Oracle الرسمية/تبعيات متحقق من SHA256؛ نجح version وتهيئة datadir. بدء الخادم فشل MY-010269 بسبب منع AF_UNIX (EPERM). لا نتائج MySQL أو concurrency فعلية |
| GitHub Actions السابق | run [#1](https://github.com/mogahedadamy/mas-marketing-os/actions/runs/50619533910) بلا jobs؛ run [#2](https://github.com/mogahedadamy/mas-marketing-os/actions/runs/50619640241) فشل runner_id=0 وsteps=[]، سجل 404. سبب عدم إسناد Runner غير مثبت. CI #3 [50646073295](https://github.com/mogahedadamy/mas-marketing-os/actions/runs/50646073295) للـcommit `be160f85` فشل أيضًا قبل تنفيذ الاختبارات: job `verify` انتهى خلال 8 ثوانٍ، runner_id=0 وrunner_name فارغ وsteps=[]، سجل 404 BlobNotFound. لم يعمل Runner ولا يوجد سبب جذري مثبت؛ لا نتيجة MySQL/CI. |
| Docker/shared/VPS وAI حي/LinkedIn | لم تختبر ولم تنشر |

## الحدود والديون
- لا حكم على جودة نموذج حي أو استهلاكه، معرف المزوّد/النموذج هو المطلوب من الإعداد وليس snapshot مثبتًا من استجابة حية؛ لا إحصاء تكلفة/ميزانية شاملة أو تصالح مع فاتورة API. لا تفعيل حي قبل قرار مستقل عن المالك.
- جميع الرسائل تسلك مسار محتوى في هذه الشريحة؛ لا توجيه مقاصد عامة للـCoordinator، لا ذاكرة علامة أو تاريخ محادثة للمزود ولا بقية أقسام الوكالة بعد.
- الاسترداد يدوي؛ لا scheduled due-time أو global kill switch أو OAuth/ردود/نشر خارجي أو Analytics حي. لا ضمان أن استضافة مشتركة تسمح بمهلة عامل مناسبة. لا دمج أو إطلاق دون إذن.
- MySQL CI والتزامن الحقيقي مطلوبان قبل إغلاق FOUNDATION-01. اختبار SQLite لا يثبت قفل InnoDB. لا idempotency key لإعادة إرسال طلب المستخدم نفسه؛ كل رسالة مستقلة، أما إعادة تسليم job نفسها فمحمية.

## نقطة الاستئناف
1. حل قيد بيئة MySQL وإتاحة Runner فعلي، تشغيل suite واختبار MySQL 8.4 لعاملين متزامنين وفحص جميع النتائج؛ دليل التشغيل في docs/FOUNDATION_RUNBOOK.md.
2. متابعة MVP-02/MVP-03: توجيه مقصد الرسائل، ذاكرة العلامة المهنية، إعداد مزودات آمن وميزانية ومراقبة التشغيل؛ لا مكالمة حية قبل اختيار المالك والإذن.
3. LinkedIn الرسمي LI-01 فقط بعد التحقق من أذونات التطبيق والحساب، ثم LI-02 للجدولة وkill switch والنتائج.
4. راجع [AI_ORCHESTRATION.md](docs/AI_ORCHESTRATION.md) وسجل [HANDOFF](docs/HANDOFF.md) و[DECISIONS](docs/DECISIONS.md) قبل العمل.

| المرحلة | الحالة |
|---|---|
| GOV-01 / DISC-01 | اعتمدت الوثائق والتقنية |
| FOUNDATION-01 | نجح Mock محليًا؛ MySQL والاستضافة غير مثبتين |
| REF-01 | تقسيم ومراجعة الجودة طبقا |
| MVP-02 | شريحة نصية أولى للوكالة منفذة واختبرت عبر Fake؛ التوسع/الحية لم يتحققا |
| MVP-03 | بوابة المسودة والموافقة متاحة؛ استكمال تجربة المحتوى |
| LI-01 / LI-02 / DEP-01 | لم يُفعّل ربط خارجي أو جدولة/استضافة إنتاجية |
