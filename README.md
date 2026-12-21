# MAS Marketing OS

نظام تشغيل لوكالة تسويق إلكتروني مدعومة بالذكاء الاصطناعي — مشروع MAS Smart Solution التابعة لـ Suda Technologies.

**المرحلة:** D-013/D-014 — التنفيذ المحلي على [codex/foundation-01](https://github.com/mogahedadamy/mas-marketing-os/tree/codex/foundation-01)؛ main مرجع الوثائق. MySQL/CI والنشر غير مثبتة.
**النطاق D-014:** منصة شخصية للمالك وحده؛ لا تسجيل عام أو مستخدمين آخرين. الأقسام والمدراء وكلاء AI.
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
| [docs/HANDOFF.md](docs/HANDOFF.md) | سجل التسليم وآلية استئناف العمل |

## المبدأ الأساسي

المالك يتواصل مع منسق/مدير تسويق واحد عبر الدردشة. المنسق يدير الأقسام والوكلاء ذوي المهارات المتخصصة، ويعرض القرارات والنتائج والموافقات المطلوبة للمالك. المستودع هو المصدر المشترك للحقيقة الفنية، وليس ذاكرة محادثة أي وكيل.

لا تحفظ مفاتيح API أو رموز OAuth أو بيانات اعتماد أو بيانات شخصية غير لازمة في Git.
