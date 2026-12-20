# امتثال المنصات وحماية الحسابات

تاريخ إعداد المرجع: 2026-12-20. القدرات والأذونات قد تتغير؛ راجع المستندات الرسمية عند التنفيذ.

## LinkedIn أولًا
- النشر الشخصي الرسمي: صلاحية `w_member_social` وOAuth، حسب موافقة التطبيق.
- تحليلات المنشورات الشخصية: `r_member_postAnalytics` عبر Community Management API لشركاء البرنامج المؤهلين.
- إدارة صفحات الشركات: واجهات Community Management مع الأدوار والصلاحيات المناسبة ومراجعات LinkedIn اللازمة.
- قراءة/إدارة المحتوى الشخصي المتقدمة قد تكون مقيدة، ومنها `r_member_social` وفق وثائق البرنامج. لا تفترض توفر التعليقات أو الرسائل أو طلبات التواصل.
- التعليقات الشخصية: اقتراح رد للمراجعة البشرية وإرساله يدويًا عند عدم وجود وسيلة رسمية مسموحة؛ لا تنشر تعليقات آلية غير أصيلة.
- لا تعد وتيرة منخفضة أو تأخير عشوائي أو محاكاة بشرية وسيلة لجعل نشاط غير مصرح به آمنًا.

## سياسة النظام
1. capability matrix لكل حساب ومنصة ونوع عملية: supported/needs_permission/manual_only/blocked.
2. استخدام OAuth الرسمي وأقل الصلاحيات؛ تعطيل اتصال الحساب عند الإلغاء أو انتهاء التفويض.
3. احترام حدود API والميزانيات الفعلية وRetry-After، مع backoff للأخطاء العابرة وعدم مضاعفة العمليات.
4. حظر الرسائل الجماعية الوهمية، التفاعل المزيف، scraping، أو الالتفاف على ضوابط المنصة.
5. تفعيل تدخل بشري عند التعليقات والرسائل والطلبات الحساسة والمحتوى الجديد غير المعتمد.
6. Checkpoint قبل التنفيذ: الحساب، الإذن، حالة الموافقة، نسخة المحتوى، الميزانية، توقيت النشر، وسياسة المنصة.
7. زر إيقاف جميع العمليات الخارجية (kill switch)، ووقف تلقائي عند تحذير أو رفض متكرر أو صلاحية غير واضحة.
8. سجل تدقيق خال من الأسرار لكل عملية، يوضح الطلب والموافقة والمخرجات والحالة وسبب المنع.
9. لا تحفظ كلمات مرور الحسابات أو ملفات جلسة المتصفح. لا تستخدم login automation أو session cookies.
10. لا تختبر على حساب حقيقي أو تنشر أول محتوى قبل موافقة المالك.

## مراجع رسمية
- https://www.linkedin.com/help/linkedin/answer/a1341387/
- https://www.linkedin.com/help/linkedin/answer/a1340567/
- https://news.linkedin.com/2026/authentic-content-and-conversations
- https://learn.microsoft.com/linkedin/consumer/integrations/self-serve/share-on-linkedin
- https://learn.microsoft.com/en-us/linkedin/marketing/community-management/community-management-overview
- https://learn.microsoft.com/en-us/linkedin/marketing/community-management/members/post-statistics

## توصيات مدير الأمن والتكاملات والجودة (تفاصيل تنفيذ مقترحة)
- OAuth Authorization Code Flow، validate state وredirect URI والمقايضة من الخادم. لا تفترض توفر refresh token برمجيًا؛ إذا انتهت الصلاحية اطلب إعادة التفويض.
- لا تصل بيانات OAuth أو مفاتيح المزود إلى النموذج أو الوكلاء، بل إلى بوابة أدوات typed/allowlisted تتأكد من الملكية والصلاحية لكل عملية.
- أخطاء 429: احترام Retry-After والحد الحقيقي؛ 401/403/قيود الحساب: إيقاف المسار والتحقق؛ لا تعاود تنفيذ عملية خارجية ذات نتيجة مجهولة بلا مصالحة. عند timeout قد يكون المنشور نجح: سجّل UNKNOWN، تحقق من معرف المنشور الرسمي أو اطلب مراجعة بشرية قبل retry.
- approval تربط نسخة immutable والحساب والمنصة والوسائط والوقت؛ لا يسمح retry بإعادة الموافقة أو تجاوزها.
- تعامل مع المحتوى المستورد كبيانات غير موثوقة (prompt injection)، فصل العلامات والملكية، سياسة الاحتفاظ والحذف وفق الإذن.
- اختبارات قبول: رفض OAuth CSRF، عدم تسريب token، منع استدعاء adapter بلا capability وموافقة، عدم تكرار النشر عبر parallel ticks أو restart، منع تكرار UNKNOWN، انتهاء token، 429/401/403، الوقت UTC، فصل العلامات، مقاومة تعليمات التعليقات، kill switch يمنع المهام المعلقة فورًا. mock adapter افتراضيًا؛ اختبار حي فقط بموافقة المالك.

مراجع إضافية:
- https://learn.microsoft.com/en-us/linkedin/shared/authentication/authorization-code-flow
- https://learn.microsoft.com/en-us/linkedin/marketing/community-management/shares/posts-api
- https://learn.microsoft.com/en-us/linkedin/shared/api-guide/concepts/rate-limits
