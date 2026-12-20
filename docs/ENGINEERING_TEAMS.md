# فرق تطوير MAS Marketing OS

## القيادة والمسؤوليات
- **المالك:** مؤسس Suda Technologies؛ يحدد الأهداف ويعتمد القرارات الجوهرية والتكاليف والنشر.
- **CTO (المنسق التقني):** يدير فريق التطوير الافتراضي، يوزع المهام، يراجع المعمارية والاختبارات، ويضمن توثيق GitHub واستمرارية العمل.
- **مدير كل فريق:** يحول التكليف إلى مهام واضحة، يتحقق من معايير القبول، يرفع المخاطر ويمرر تسليمًا موثقًا للـCTO.
- **CMO/Coordinator:** المدير التسويقي داخل المنتج، منفصل عن قيادة التطوير.

## فرق التطوير
هذه أدوار افتراضية في المشروع وليست تعيينات بشرية أو عقود توظيف. الوكلاء يفعّلون بحسب المرحلة، ولا يفترض استمرار تشغيلهم خارج الجلسة.

| الفريق | المدير | نطاق المساءلة | المهارات المطلوبة |
|---|---|---|---|
| المنتج وتجربة المستخدم | Product & UX Manager | رحلة المالك، أولوية الدردشة وتجاوب الواجهة | PRD, UX research, responsive design, accessibility, acceptance |
| هندسة المنصة | Engineering & Platform Manager | المعمارية والعقود والباك إند والبيانات | System design, API, SQL, migrations, modular design, queues |
| الواجهة | Frontend Lead | الويب وتجربة الدردشة والموافقات | UI components, accessibility, responsive layouts, performance |
| الوكلاء والمهارات | AI Orchestration Lead | منسق CMO وSkills والذاكرة والأدوات | Multi-agent planning, structured outputs, evaluation, versioning, isolation |
| التكاملات | Integration Lead | OAuth وadapters والمنصات الرسمية | OAuth, webhooks, API capability detection, rate limits |
| الأمن والامتثال | Security & Compliance Lead | حماية الحسابات والبيانات وحدود التنفيذ | Threat modeling, RBAC, secret management, platform policies |
| إعادة الهيكلة وجودة الكود | Refactoring & Code Quality Lead | مراجعة حدود المكونات، معالجة التضخم والتكرار والديون ذات الأولوية وضمان عدم تغيير السلوك | Modular design, SOLID, cohesion/coupling, dependency analysis, regression testing, [mas-refactoring](../.agents/skills/mas-refactoring/SKILL.md) |
| الاختبارات والجودة | QA Lead | اختبارات القبول والتكامل والانحدار | Unit, integration, E2E, concurrency, fault injection |
| البنية التحتية والنشر | DevOps Lead | حزم الاستضافة واستعادة النسخ والعمليات | Shared hosting, managed deployments, VPS, CI/CD, monitoring, backup |
| التوثيق والتسليم | Engineering Operations Lead | سجل القرارات والحالة والتسليم ومرجعية Git | Git workflows, ADR, runbooks, handoff management |

في هذه الدورة عُهدت مراجعات متخصصة إلى ثلاثة وكلاء: Engineering & Platform Manager؛ Product & UX Manager؛ Integrations/Security/QA Manager. أكملوا توصيات التخطيط فقط؛ لم يكتبوا كودًا، ولم يتصلوا بحسابات أو منصات، ولم ينشروا شيئًا. التخصصات الأخرى معرفة تنظيميًا وتُفعّل عند تكليف مهامها.

## قواعد التعاون
- لا تكرر فرق العمل المهام أو تعدل الملف نفسه في الوقت نفسه دون تنسيق CTO.
- كل فريق يعمل وفق قرار ومعيار قبول وملكية ملفات واضحة؛ يسجل نتائج مخرجاته وموانعه.
- CTO يجمع التسليم ويراجع النتائج ويحدث الحالة والقرار؛ المالك يعتمد أي قرار تأسيسي أو تغيير في النطاق.
- شركات/هوية المنصات التسويقية والوكلاء داخل المنتج ليست نفس فريق التطوير.
- لا تفترض أن أحدًا يتابع المشروع آليًا أو بشكل دائم: أعد قراءة المستندات عند تفعيل أي وكيل جديد.

## فريق إعادة الهيكلة وجودة الكود
- يعمل مع Frontend Lead وEngineering & Platform Manager وAI Orchestration Lead وQA Lead، ولا يحل محلهم.
- يراجع كل دفعة قبل اعتبارها مكتملة: فصل المسؤوليات، حدود الوحدات، التكرار، الاعتماد الدائري، تعقيد الدوال، قابلية الاختبار، وتوافق العقود.
- يحدد الديون ذات الأولوية ويقترح معالجة قابلة للقياس بدلاً من إعادة كتابة شاملة أو تنظيف لا ينتهي.
- مدير الفريق دور تنظيمي مخصص من الآن؛ يُفعّل عند أول دفعة برمجية فعلية. لا توجد أعمال refactoring منفذة حاليًا لأن التطبيق لم يبدأ.
