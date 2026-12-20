# ADR-0001 — اختيار التقنية ومبدأ الاستضافة
- التاريخ: 2026-12-20
- الحالة: **معتمد من المالك كحزمة التنفيذ المستهدفة — التحقق العملي PoC قيد التنفيذ.**
- المتطلبات المرجعية: D-001–D-010، P-006 وP-009.
- اعتمد المالك الحزمة المقترحة صراحة في 2026-12-20؛ لا تمثل هذه الموافقة نجاح تشغيل أو اختبار أو اعتمادًا للإطلاق.

## سياق القرار
المشروع وكالة AI بواجهة دردشة للمالك، وكيل CMO وأقسام متخصصة، مهام دائمة وموافقات بشرية، ربط رسمي للمنصات وتحليل الأداء مع LinkedIn أولًا. شرط مهم: موقع سهل الاستضافة والنقل، بما في ذلك shared hosting عندما تتوفر متطلبات العامل الخلفي وCron.

العمل في MVP قائم على استدعاء مزودي نماذج عبر API، لا تدريب نماذج على السيرفر ولا معالجة فيديو ثقيلة داخليًا. لا نفترض موافقة LinkedIn على صلاحيات متقدمة قبل التحقق.

## البديل الموصى به
| الطبقة | التقنية المقترحة |
|---|---|
| Backend | Laravel 13، PHP 8.4 كنسخة مستهدفة (Laravel 13 يتطلب 8.3 أو أحدث؛ اختبر الإصدار المستهدف) |
| Frontend | React 19، TypeScript، Inertia، Vite؛ بدون SSR إجباري |
| Design system | Tailwind CSS، shadcn/ui بمكونات قابلة لإعادة الاستخدام وRTL عند الحاجة |
| Database | MySQL 8.4 LTS مرجع أولي؛ MariaDB المتوافق خيار بعد تشغيل اختبارات توافق فعلية، وPostgreSQL بديل مستقبلي إن لزم |
| Queue / cache | Laravel database driver وDB locks/cache أولًا؛ Redis اختياري عند زيادة الحمل، لا يلزم للاستضافة المشتركة في MVP |
| Jobs / scheduler | Laravel queue worker وscheduler؛ وضع cron محدود للعمل القصير على shared؛ workers مستمرة على managed/VPS |
| AI | Laravel AI SDK داخل ProviderGateway قابل للاستبدال، مع Custom Agent Orchestrator وحالة المهمة والموافقات محفوظة في DB |
| Integrations | platform adapters + OAuth 2.0 رسمي + capability matrix، fail-closed |
| Media | filesystem private محلي أولًا، object storage اختياري لسلامة النقل والتوسع |
| Deploy | حزمة PHP + ملفات الواجهة المجمعة، أو managed web/worker/db، أو Docker Compose على VPS؛ Docker ليس شرطًا لكل استضافة |
| Quality | PHPUnit/Pest، PHP static analysis/Pint، TypeScript/ESLint، frontend tests وPlaywright حسب النطاق؛ CI واختبارات الانحدار بعد اختيار التهيئة |

لا يتم تشغيل Node server للواجهة عندما تكون أصول React/Vite مبنية مسبقًا مع Inertia بدون SSR. Node/Composer مطلوبان في بيئة التطوير/البناء؛ وقد يثبت Composer dependencies في CI ويُسلّم artifact متوافق مع بيئة الإنتاج. يجب ألا يوضع جذر Laravel أو ملف .env في document root؛ استخدم public/.

## سبب التوصية
- Laravel يوفر طابور المهام والجدولة وقواعد البيانات والمصادقة ومكونات backend في framework واحد، مما يقلل عدد خدمات البنية الأولية؛ لا يعفي من تنفيذ الحماية واختبارها.
- Starter kit الرسمي لـLaravel 13 يدعم React 19 وTypeScript وInertia وTailwind وshadcn/ui؛ واجهة حديثة مع نشر تطبيق واحد بدل خدمة frontend وbackend منفصلتين في البداية.
- Laravel AI SDK يوفر واجهة للوكلاء وstructured output وعدة مزودات. لا نعطي SDK التحكم بالصلاحيات أو الأفعال الخارجية؛ نفصل ProviderGateway عن Orchestrator وسياسة الامتثال.
- أهداف الاستضافة: تطبيق قابل للنقل دون الاعتماد على خدمة serverless أو قاعدة بيانات بعينها كمزود. مع ذلك، ليس كل مضيف مشترك قادرًا على تشغيل التطبيق.

## البدائل والمقايضات
| البديل | القوة | لماذا لم نوصِ به كأساس الآن |
|---|---|---|
| Next.js/Node/NestJS + React/SQL | TypeScript موحد، realtime، بنية ممتازة للـAPI | التطبيق الديناميكي يحتاج بيئة Node أو adapter متوافق؛ يلزم أيضًا workers/scheduler وبنية مناسبة. على managed/VPS بديل منافس قوي، لكن دعم shared غير مضمون |
| Python/FastAPI أو Django + AI SDK + React | منظومة غنية للـML، معالجة البيانات | تشغيل ويب Python مع worker وخدمات إضافية قد يعقد shared والعمليات؛ مناسب لاحقًا كخدمة AI متخصصة إذا احتجنا تدريبًا أو معالجة محلية |
| React/Vite فقط + خدمات managed مثل Supabase | واجهة سريعة وخدمات جاهزة | static frontend وحده لا يحمي الأسرار أو يدير jobs مستقلة وموافقات؛ يمكن استخدام backend مُدار لكن قد يقلل سهولة النقل إلى shared التقليدي. خيار جيد إذا تغيرت أولوية الاستضافة |
| WordPress/plugin أو n8n وحده | تسريع محتوى أو workflows محددة | محرك الوكالة وحالتها وعقود الموافقة والمهارات والتدقيق يحتاج تطبيقًا مخصصًا ويسهل حمايته واختباره ضمن حدودنا؛ يمكن الاستفادة من n8n كتكامل خارجي لاحقًا |
| Microservices من اليوم الأول | فصل النشر والتوسع لكل خدمة | زمن وعمليات وتنسيق وتكلفة إضافية قبل الحاجة؛ ابدأ Modular Monolith بحدود وحدات قابلة للفصل |

لا يوجد معيار أداء مقاس للمشروع بعد. المقارنة نوعية مبنية على fit للمتطلبات، وليست benchmark أو ضمان تكلفة/سرعة.

## تشغيل المهام في الاستضافات
- shared: PHP CLI وHTTPS وSQL وCron مسموح له، outbound HTTPS، حدود وقت/ذاكرة مناسبة، document root صحيح، تخزين خاص. ينفذ cron دفعات مهام قصيرة bounded worker؛ يحدد per-job timeout وretry window ويمنع overlap ويفحص idempotency. `--max-time` ليس ضمانًا لإيقاف مهمة جارية؛ لا تتجاوز سياسات المضيف. إذا لم تسمح الاستضافة بمدة/دورية مناسبة، تحتاج managed worker أو VPS؛ لا تعد بتشغيل تلقائي موثوق حينها.
- managed/VPS: عملية web + worker + scheduler دائمة/مُدارة + DB. تظل عقود المهام والبيانات نفسها، ويمكن تفعيل Redis وobject storage دون إعادة بناء النظام.
- واجهة الدردشة: polling لحالة المهام كبداية لتوافق shared؛ WebSocket/SSE اختياري لاحقًا عند بيئة داعمة.
- جميع الاستدعاءات الخارجية عند نقطة التنفيذ تتحقق من capability، approval revision، idempotency، وkill switch.

## Modular Monolith — حدود المكونات المقترحة
Identity/Brands, Conversation, Orchestrator, AgentSkills, Tasks, Content, Approval, Integration, Publishing, Community, Analytics, Compliance, Audit, Storage. كل وحدة تفصل application/domain من persistence/adapter وUI، حسب الحاجة دون طبقات شكلية. اتبع mas-refactoring وAGENTS من أول commit.

## القرار التالي والاختبار
بعد موافقة المالك على المرشح (تمت الموافقة):
1. إنشاء فرع تنفيذ، تثبيت إصدارات dependencies، تهيئة المشروع والواجهة والبيئة وCI الأولي.
2. PoC: دردشة محفوظة ← مهمة لاثنين من الأدوار ← مسودة mock ← approval gate ← queue mock publishing ← نتيجة وسجل.
3. إثبات job يستمر بعد إغلاق المتصفح، resume بعد restart، duplicate execution وunknown external outcome لا يؤديان إلى نشر مكرر، mock provider وتكامل رسمي لا يفتح إلا بعد الموافقة.
4. اختبارات تشغيل MySQL وبيئة PHP 8.4؛ verify build بدون Node runtime، وخطة cron لبيئة shared تم التحقق من متطلباتها. بديل MariaDB فقط بعد test matrix، لا اعتبار ORM وحده ضمانًا للتوافق.
5. اعتماد ADR النهائي أو تعديله وفق نتائج PoC ثم التوسع على خطة ROADMAP. لا تربط حسابًا شخصيًا في PoC دون إذن.

## مصادر رسمية راجعها CTO في 2026-12-20
- https://laravel.com/php/docs/releases
- https://laravel.com/php/docs/deployment
- https://laravel.com/php/docs/13.x/starter-kits
- https://laravel.com/php/docs/13.x/ai-sdk
- https://laravel.com/php/docs/13.x/queues
- https://laravel.com/php/docs/scheduling
- https://laravel.com/php/docs/13.x/database
- https://nextjs.org/docs/app/getting-started/deploying
- https://docs.djangoproject.com/en/6.0/howto/deployment/
- https://docs.cpanel.net/cpanel/advanced/cron-jobs/
- https://docs.cpanel.net/cpanel/software/multiphp-manager-for-cpanel/
- https://dev.mysql.com/doc/refman/8.4/en/faqs-general.html
