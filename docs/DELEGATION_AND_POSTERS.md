# دليل التشخيص الآمن وخزنة المفاتيح وتوزيع المودلات واستوديو البوسترات (D-023)

> **تنبيه الترقيم:** حُجز الرقم **`D-022`** في الالتزام المرجعي `01821a2` لصالح تكليف **LI-03** ([docs/LI03_AGY_AR.md](LI03_AGY_AR.md))؛ لذلك سُجّلت دفعة تشخيص الأخطاء وخزنة المفاتيح (بما فيها `Token Router`) وتوزيع النماذج على الأقسام واستوديو تصميم البوسترات برقم **`D-023`**. الوضع الافتراضي في المستودع يبقى `MAS_AI_DRIVER=mock` وربط LinkedIn معطّلًا.

## 1. رسائل الخطأ التشخيصية الآمنة والتنبيهات العائمة (`ToastStack`)

- **`app/Modules/AI/AiFailure.php`**: يترجم استثناءات المزوّد إلى رسائل عربية ثابتة ومفهومة للمالك دون تمرير نص الخطأ الخام أو أي مفتاح API أو محتوى الموجه:
  - `AUTH` (`401/403`): رفض مفتاح API أو الصلاحية.
  - `CREDITS` (`402`): نفاد الرصيد أو انتهاء الاشتراك لدى المزوّد.
  - `MODEL_NOT_FOUND` (`404`): معرّف النموذج غير متوفر لدى المزوّد.
  - `RATE_LIMIT` (`429`): تجاوز حد الطلبات المؤقت.
  - `SERVER_ERROR` (`5xx`): عطل مؤقت لدى خادم المزوّد (دون إعادة إرسال تلقائية).
  - `PROVIDER`: تعذّر الاتصال أو استجابة غير متوقعة.
- **`resources/js/components/ToastStack.tsx`**: مكوّن التنبيهات العائمة RTL في [Dashboard.tsx](../resources/js/Pages/Dashboard.tsx) ليحل محل شريط `FlashNotice` المكرر كمصدر وحيد للإشعارات:
  - تختفي تنبيهات النجاح تلقائيًا بعد `6` ثوانٍ.
  - تبقى تنبيهات الأخطاء ظاهرة (`role="alert"`) حتى يغلقها المالك يدويًا.
  - لا تظهر رسالة واحدة مرتين على الشاشة.

## 2. خزنة الاتصالات والمفاتيح المشفّرة (`Token Router` / `OpenAI-Compatible`)

- **الترحيل:** `database/migrations/2026_12_21_000012_create_orchestrator_delegation_and_posters.php` ينشئ جدولَي `ai_provider_connections` و`agent_model_routes` ويضيف حقول `caption` و`hashtags` و`poster_*` إلى `drafts`.
- **حماية SSRF (`app/Modules/Providers/SafeExternalUrl.php`):** يسمح فقط بعناوين `HTTPS` عامة للموجّهات المخصصة (`openai_compatible`)، ويرفض `http://` و`localhost` ونطاقات `.local` و`.internal` و`.localhost` وعناوين IP الحرفية وبيانات `userinfo` و`query/fragment`.
- **خزينة المفاتيح (`app/Modules/Providers/ProviderConnectionVault.php`):**
  - تدعم حتى `15` اتصالًا مشفّرًا للمالك الواحد (وفق `D-014`).
  - تشمل 6 أنواع مزوّدين في `ProviderCatalog.php`: `openai`, `gemini`, `anthropic`, `openrouter`, `groq`, و`openai_compatible` (مثل **Token Router** وأي بوابة OpenAI-Compatible آمنة).
  - المفتاح الواحد في الخزينة يمكن أن يخدم عدة نماذج مختلفة على عدة أقسام في الوقت نفسه، مع اكتشاف النماذج الحية وتخزينها مؤقتًا للعرض في القوائم المنسدلة.
- **التكامل مع Laravel AI SDK (`SingleStepProviderFactory.php`):** يمرّر `openai_compatible` عبر `OpenAiCompatibleGateway` و`OpenAiCompatibleProvider` دون إعادة محاولة أو إعادة توجيه.

## 3. توزيع النماذج على الأقسام الستة (`RoleModelRouter`)

- **الأدوار الستة المدعومة:** `cmo`، `writer`، `reviewer`، `creative_director`، `poster_designer`، `community`.
- **`app/Modules/Providers/RoleModelRouter.php` و`ResolvedModelTarget.php`**: يحددان ديناميكيًا الاتصال والمفتاح والنموذج المناسب لكل دور وقت التنفيذ، مع العودة إلى المزوّد الرئيسي عند غياب تخصيص للدور.
- **`app/Modules/AI/LaravelAiProviderGateway.php`**: يفحص عدم تسريب كلٍ من المفتاح الاحتياطي والمفتاح النشط للدور، ويحوّل أخطاء المزوّد عبر `AiFailure::fromProviderException()`.
- **الواجهة (`SettingsDialog.tsx`):** تبويب فرعي مستقل داخل «مزوّد الذكاء الاصطناعي» بعنوان **«خزنة المفاتيح وتوزيع المودلات (Delegation)»** يضم `ConnectionVaultSection.tsx` و`DelegationMatrixSection.tsx` (دون المساس بالتبويب الافتراضي الرئيسي وميزانيته).

## 4. فريق التصميم الجرافيكي واستوديو البوسترات ومعاينة المنشور النهائي

- **استخلاص الكابشن والهاشتاجات (`app/Modules/Agency/MarketingCopyFormatter.php`):** يفصل النص التسويقي والهاشتاجات تلقائيًا في `RunPipeline` و`CompleteAiStage`، ويتيح تحريرهما في `EditDraft` و`DraftController`.
- **مولّد البوستر المحلي (`app/Modules/Agency/LocalPosterRenderer.php`):** يُنشئ SVG محليًا محميًا بترميز XML آمن (دون حقن) يدعم:
  - **4 مقاسات:** `1080x1080`، `1080x1350`، `1200x627`، `1080x1920`.
  - **5 أنواع تصميم:** `social_poster`، `carousel_cover`، `quote_card`، `infographic`، `product_launch`.
  - **3 لغات:** `ar` (RTL)، `en` (LTR)، `bilingual`.
- **مولّد الصور الحي (`app/Modules/AI/ImageGenerationGateway.php`):** يدعم نقاط توليد الصور الرسمية لـ OpenAI وOpenRouter/Token Router (`/images/generations`) وGoogle Gemini Imagen (`:predict`) مع التحقق من البصمة السحرية للملف (`PNG/JPEG/WEBP`) وحد الحجم (`<= 8MB`) ومنع إعادة المحاولة وإعادة التوجيه.
- **الخدمة والحماية (`PosterDesignerService.php` و`DraftPosterController.php`):**
  - يُعيد ضبط حالة الموافقة إلى غير معتمد عند تغيير البوستر لمسودة كانت معتمدة سابقًا.
  - يقدّم الصورة عبر `GET /drafts/{draft}/poster` بترويستَي `X-Content-Type-Options: nosniff` و`Content-Security-Policy: sandbox`.
- **الواجهة (`PosterDesignForm.tsx` و`DraftCard.tsx`):** تعرض زر «تصميم بوستر»، نموذج المقاس/النوع/اللغة/ملاحظات المصمم، معاينة المنشور النهائي (صورة البوستر + الكابشن + شرائح الهاشتاجات + رابط التحميل) قبل الاعتماد البشري النهائي.

## 5. مسارات HTTP والنسخ الاحتياطي

| المسار | المتحكم | الوصف |
|---|---|---|
| `POST /settings/connections` | `OrchestratorDelegationController@storeConnection` | حفظ اتصال/مفتاح مشفّر في الخزينة (بما في ذلك `openai_compatible`) |
| `DELETE /settings/connections/{connection}` | `OrchestratorDelegationController@destroyConnection` | حذف اتصال من الخزينة |
| `POST /settings/connections/{connection}/models` | `OrchestratorDelegationController@discoverConnectionModels` | جلب النماذج الحية للاتصال (`throttle:20,1`) |
| `POST /settings/delegation` | `OrchestratorDelegationController@saveRoute` | تعيين اتصال ونموذج لدور/قسم معين |
| `POST /drafts/{draft}/design-poster` | `DraftPosterController@design` | إنتاج بوستر للمسودة (محلي `mock_svg` أو حي `ai_image`) |
| `GET /drafts/{draft}/poster` | `DraftPosterController@show` | عرض/تحميل البوستر داخل Sandbox آمن |

- **النسخ الاحتياطي (`WorkspaceBackup.php`):** شمل جدولي `ai_provider_connections` و`agent_model_routes` مع الحفاظ على التشفير وعدم تصدير الأسرار كنص صريح.

## 6. ملخص التحقق والأحجام

- **إعادة الهيكلة (`mas-refactoring`):** جميع ملفات `D-023` الجديدة/المعدلة دون عتبات الحجم (أكبر PHP: `ProviderModelDiscovery.php` بـ `349` سطرًا؛ أكبر TSX: `DraftCard.tsx` بـ `187` سطرًا).
- **`php -l`:** `202` ملف PHP بلا أخطاء.
- **SQLite PHPUnit:** `155` اختبارًا، `1508` تحققًا، `0` فشل، `3` تخطي (اختبارات التزامن الخاصة بـ MySQL).
- **MySQL 8.4.13 (Docker معزول `mas_foundation_test` / `mas_ci`):** `28/28` اختبارًا، `278` تحققًا، `0` فشل، `0` تخطي.
- **الواجهة والمتصفح:** `npm run typecheck` و`npm run build` (`vite` 2185 وحدة)، وجميع فحوص Chromium الأربعة (`ai_ui_smoke.py`، `smoke.py`، `li02_ui_smoke.py`، وفحص `D-023` للخزينة والمصفوفة والبوستر و`naturalWidth > 0` و`.toast-card`) على `1440/390/320px` بصفر طلبات خارجية وصفر أخطاء صفحة وصفر تمرير أفقي.
