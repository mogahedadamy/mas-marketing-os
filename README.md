# MAS Marketing OS

نظام تشغيل لوكالة تسويق إلكتروني مدعومة بالذكاء الاصطناعي — مشروع MAS Smart Solution التابعة لـ Suda Technologies.

**المرحلة:** FOUNDATION-01 / MVP-02/03 — تطبيق شخصي بمالك واحد ومحرك وكالة نصي، توجيه مقصد وذاكرة علامة وإعداد مزوّد وحدود الاستخدام (D-013/D-014)؛ الوضع الافتراضي Mock. راجع الحالة الفعلية قبل أي نشر.
**النطاق:** مستخدم بشري واحد فقط؛ الوكالة وفرقها ومدراؤها وكلاء AI. لا SaaS أو تسجيل عام.
**الأولوية الأولى:** العلامة الشخصية والمهنية للمؤسس على LinkedIn.

## ابدأ من هنا

| المستند | الغرض |
|---|---|
| [AGENTS.md](AGENTS.md) | تعليمات ملزمة لسير عمل وكلاء التطوير وتسليم العمل |
| [PROJECT_STATE.md](PROJECT_STATE.md) | الحالة الفعلية وآخر نقطة توقف والخطوة التالية |
| [docs/PRODUCT_VISION.md](docs/PRODUCT_VISION.md) | الرؤية، المتطلبات والهيكل التنظيمي |
| [docs/DECISIONS.md](docs/DECISIONS.md) | سجل القرارات المؤكدة والمقترحات المفتوحة |
| [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) | تصور معماري أولي غير معتمد نهائيًا |
| [ADR-0001](docs/adr/0001-proposed-technology-stack.md) | التقنية المعتمدة والتحقق العملي المستهدف |
| [docs/PLATFORM_COMPLIANCE.md](docs/PLATFORM_COMPLIANCE.md) | حدود التكامل والموافقات وسلامة الحسابات |
| [docs/ROADMAP.md](docs/ROADMAP.md) | خطة مراحل مقترحة ومعايير قبول |
| [docs/ENGINEERING_TEAMS.md](docs/ENGINEERING_TEAMS.md) | الفرق ومدراؤها ومسؤولياتهم |
| [MAS Refactoring Skill](.agents/skills/mas-refactoring/SKILL.md) | فصل المكونات، جودة الكود وإعادة الهيكلة الآمنة |
| [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) | خيارات الاستضافة وقابلية النقل |
| [docs/UX.md](docs/UX.md) | تجربة الموقع المقترحة |
| [docs/FOUNDATION_RUNBOOK.md](docs/FOUNDATION_RUNBOOK.md) | تشغيل التطبيق التجريبي وقواعد الاستضافة والتحقق |
| [docs/AI_ORCHESTRATION.md](docs/AI_ORCHESTRATION.md) | محرك الوكالة، مهارات AI، إعداد التجربة وحدودها |
| [docs/AGENCY_CONTEXT.md](docs/AGENCY_CONTEXT.md) | المقاصد وذاكرة العلامة وإعداد المزوّد والميزانية |
| [docs/LI02_PUBLISHING.md](docs/LI02_PUBLISHING.md) | محرك النشر والجدولة ومفتاح الإيقاف والصلاحيات والتحليلات (LI-02) |
| [docs/DEP01_DEPLOYMENT.md](docs/DEP01_DEPLOYMENT.md) | دليل النشر على VPS والاستضافة المشتركة والنسخ الاحتياطي (DEP-01) |
| [docs/HANDOFF.md](docs/HANDOFF.md) | سجل التسليم وآلية استئناف العمل |

## المبدأ الأساسي

المالك يتواصل مع منسق/مدير تسويق واحد عبر الدردشة. المنسق يدير الأقسام والوكلاء ذوي المهارات المتخصصة، ويعرض القرارات والنتائج والموافقات المطلوبة للمالك. المستودع هو المصدر المشترك للحقيقة الفنية، وليس ذاكرة محادثة أي وكيل.

لا تحفظ مفاتيح API أو رموز OAuth أو بيانات اعتماد أو بيانات شخصية غير لازمة في Git.

## التشغيل التجريبي

اتبع [دليل FOUNDATION-01](docs/FOUNDATION_RUNBOOK.md). موصل AI النصي موجود ومختبر عبر Fake HTTP، ولم يستخدم أي مفتاح حي أو نموذج مدفوع أو حساب LinkedIn أو نشر خارجي. الوضع الافتراضي Mock والنسخة ليست معتمدة للإنتاج.
