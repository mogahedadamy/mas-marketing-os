# FOUNDATION-01 — التشغيل والتحقق

هذا إثبات مسار داخلي للوكالة على فرع التطوير، وليس إصدار إنتاجيًا. يظل وضع CMO والكتابة والمراجعة deterministic mock افتراضيًا. أضيف موصل AI نصي اختياري مُتحقق عبر HTTP fake فقط (راجع [AI_ORCHESTRATION.md](AI_ORCHESTRATION.md))؛ لا اتصال AI حي أو OAuth أو نشر أو ردود خارجية.

## تشغيل محلي (PHP 8.4، Composer 2، Node 22.12+ أو 24، MySQL 8.4)
1. أنشئ قاعدة بيانات خاصة ومستخدمًا محدود الصلاحيات. انسخ `.env.example` إلى `.env`، وضع بيانات قاعدة البيانات وقيم الإعداد المحلية المناسبة؛ لا تحفظه في Git.
2. نفّذ:
   ```sh
   composer install --no-interaction --prefer-dist
   npm ci --no-audit --no-fund
   npm run typecheck
   npm run build
   php artisan key:generate
   php artisan migrate
   php artisan mas:owner-create owner@example.test
   ```
   أمر إنشاء المالك يطلب كلمة مرور قوية وتأكيدها بشكل مخفي؛ استبدل البريد باسم المستخدم الخاص بك. لا يوجد حساب افتراضي أو تسجيل عام. D-014: الأمر يُستخدم مرة واحدة فقط؛ يرفض أي حساب ثانٍ حتى لو اختلف البريد. لا إدارة حسابات بشرية أخرى. عند فقد بيانات الدخول لا تحذف سجل المالك؛ اطلب إجراء استرداد/تدوير آمن يحفظ بياناته (لا يوجد مسار reset عام حاليًا).
3. في نافذتين منفصلتين للتجربة:
   ```sh
   php artisan serve --host=127.0.0.1 --port=8000
   php artisan queue:work --sleep=2 --tries=3 --timeout=120
   ```
   افتح http://127.0.0.1:8000. خادم artisan محلي للتطوير، وليس خادم إنتاج. يجب تشغيل worker لكي تكتمل المهام؛ حفظها في DB يجعلها مستقلة عن المتصفح.
4. في تجربة المسار: سجل الدخول → أنشئ محادثة → اكتب طلب محتوى → انتظر اكتمال الأقسام → اعتمد أو ارفض مسودة → اضغط محاكاة النشر (لا نشاط خارجي) → تحقق من الرسالة وحالة المسودة.
5. لاسترداد المهام المتعثرة والمتروكة (بعد التحقق من حالة النظام): `php artisan mas:recover-pending --age=5`. بالنسبة إلى AI، الأمر يعيد فقط enqueue مراحل queued الآمنة ويوقف claims المنتهية دون إعادة دفع تكلفة محتملة. لا تعتمد تلقائيًا على استعادة أو إعادة نشر خارجي؛ النشر محاكاة فقط.

## تجربة Docker Compose (غير إنتاجية)
- Docker/Compose غير مطلوبين للمشروع على PHP أو الاستضافة المشتركة. الملفات المرفقة طريقة أولية قابلة للتجربة فقط؛ لم يتم تشغيلها هنا لغياب Docker.
- جهّز .env مع محركات DB/cache/session/queue الافتراضية، وكلمتي مرور منفصلتين عشوائيتين `DB_PASSWORD` و`MYSQL_ROOT_PASSWORD`. لا تحفظ الأسرار في Git.
- الأوامر:
  ```sh
  docker compose build
  docker compose up -d db
  docker compose run --rm web php artisan key:generate --show
  # احفظ APP_KEY الناتج في .env محليًا؛ لا تشاركه.
  docker compose run --rm web php artisan migrate
  docker compose run --rm web php artisan mas:owner-create owner@example.test
  docker compose up -d
  ```
- web منفذ loopback فقط، DB غير مكشوف خارجيًا؛ worker وscheduler منفصلان. لا تعرض artisan serve على الإنترنت.
- الإنتاج على VPS يحتاج HTTPS وweb server (مثل Nginx + PHP-FPM)، صلاحيات صحيحة، supervision للعمال والمراقبة، backup/restore، وأسرار تشغيل آمنة. يراجع DevOps المسار على استضافة فعلية قبل الإطلاق.

نطاق worker الحالي يدعم enqueue فوريًا واستعادة صريحة؛ لا يدعم اختيار وقت نشر مستقبلي بعد.

## الاستضافة المشتركة
- يجب توفر PHP CLI 8.4 وإضافاته، MySQL متوافق مثبت بالاختبار، HTTPS، اتصال خارجي مستقبلي، Cron ومهلة عمليات مناسبة وdocument root يقتصر على public/.
- بناء frontend وComposer artifact في CI أو جهاز تطوير متوافق؛ لا حاجة إلى Node server في الإنتاج.
- بعد التحقق من المضيف يمكن تشغيل عامل قصير عبر cron (مع lock لمنع التداخل وحدود مهلة مناسبة)، دون إتاحة endpoint عام لاستدعاء العامل. لا يوجد حاليًا جدول نشر خارجي ولا تفعيل حسابات.
- عند غياب Cron وworker أو عدم توافق مهلة العمل، تكون الاستضافة المشتركة غير كافية للوكالة كاملة؛ استخدم عاملًا مُدارًا أو VPS.

## الاختبارات
```sh
composer validate --strict
npm run typecheck
npm run build
php artisan test
```
- CI يستخدم MySQL 8.4؛ يجب أن تشير متغيرات البيئة إلى قاعدة اختبار منفصلة فقط. لا تشغل الاختبارات على بيانات إنتاجية.
- اختبار SQLite محلي: `DB_CONNECTION=sqlite DB_DATABASE=:memory: php artisan test` بعد تهيئة APP_KEY في بيئة الاختبار.
- نتائج التحقق الفعلية موجودة في PROJECT_STATE.md وdocs/HANDOFF.md. انظر CI لتأكيد MySQL؛ إعداد Workflow وحده لا يعني أنه ناجح.
- لا اختبار حقيقي لـLinkedIn أو مزود نموذج أو نشر أو رسوم، قبل اعتماد المالك والصلاحيات.

## تجربة متصفح قابلة للتكرار (اختيارية)
النص `tests/Browser/smoke.py` يحتاج Python Playwright ومتصفح Chromium مثبتًا، ويعمل فقط على عنوان loopback. جهّز مثيل mock وقاعدة بيانات SQLite تجريبية دائمة ومستخدمًا مؤقتًا/عاملًا مستقلًا (لا تستخدم حسابًا أو بيانات فعلية). مرّر `MAS_SMOKE_URL` و`MAS_SMOKE_EMAIL` و`MAS_SMOKE_PASSWORD` محليًا؛ `MAS_SMOKE_CHROMIUM` اختياري لمسار binary. ثم `python tests/Browser/smoke.py`. لا تُحفظ بيانات الاعتماد التجريبية أو الصور في Git.

## نتيجة إعادة محاولة MySQL في D-012
- أُحضرت حزم Oracle MySQL Community 8.4.13 (حزمة 8.4.13.1) الرسمية مع تبعياتها، وتحققت SHA256 من بيانات مستودعات الحزم. نجح تنفيذ `mysqld --no-defaults --version` و`mysqld --initialize-insecure` في مجلد تجريبي خاص خارج المستودع.
- محاولة بدء الخادم رفضتها بيئة العمل (`MY-010269: Can't start server: UNIX Socket : Operation not permitted`). يؤكد إنشاء `AF_UNIX` في Python الخطأ EPERM؛ TCP loopback متاح لكن لا يثبت عمل MySQL. لم يتم التحايل على قيود البيئة. لا اختبارات MySQL فعلية أو نتائج التزامن حتى الآن.
- CI السابق: run 50619533910 لم ينشئ job، run 50619640241 سجّل `runner_id: 0`, `runner_name: ""`, `steps: []` وانتهى خلال 6 ثوانٍ؛ طلب سجله أعاد 404 BlobNotFound. لا دليل على بدء Runner ولا سبب جذري مثبت.
- Workflow الجديد يدعم `workflow_dispatch`، يثبت lockfiles إلزاميًا ويثبت نسخة الخادم عبر `SELECT VERSION()` ويجري الاختبارات المعزولة على SQLite وMySQL منفصلتين؛ يجب التحقق من التنفيذ الفعلي على Runner متاح.
- معيار إغلاق الفجوة: MySQL 8.4 حقيقي، DB اختبار منفصلة باسم `mas_foundation_test` ومستخدم محدود `mas_ci` على loopback؛ شغّل الاختبارات مع `DB_CONNECTION=mysql` وبيانات DB التجريبية فقط. اختبر كذلك عاملين متزامنين على نفس run باستخدام Provider Fake، وانتهاء claim وتجاهل النتيجة المتأخرة وعدم تكرار المسودة والموافقة على النسخة الدقيقة. لا تستخدم قاعدة الإنتاج مطلقًا.

- CI #3 [50646073295](https://github.com/mogahedadamy/mas-marketing-os/actions/runs/50646073295) للـcommit `be160f85` فشل أيضًا قبل تنفيذ الاختبارات: job `verify` انتهى خلال 8 ثوانٍ، runner_id=0 وrunner_name فارغ وsteps=[]، سجل 404 BlobNotFound. لم يعمل Runner ولا يوجد سبب جذري مثبت؛ لا نتيجة MySQL/CI.

## ترقية D-013/D-014
- احفظ نسخة احتياطية آمنة للقاعدة وAPP_KEY قبل الترقية. Migration single-owner تحفظ سجل المالك القائم وتوقف الترقية إذا وجدت أكثر من سجل مستخدم؛ راجع البيانات والنسخة الاحتياطية يدويًا، لا تحذف حسابًا آليًا. قيد unique على owner_slot=1 في الإدراج العادي ومصادقة canonical slot؛ لا حساب ثانٍ عبر التطبيق.
- اترك MAS_AI_DRIVER=mock وMAS_AI_LEGACY_ENABLED=false حتى اعتماد حي مستقل. الإعدادات الشخصية من الدردشة، راجع AGENCY_CONTEXT.md. قبل تفعيل أي AI، تحقق من النموذج والسعر والخصوصية والميزانية الفعلية.
- اختبار التزامن MySQL الجديد يفحص تنافس مهمتين مختلفتين على آخر محاولة وحجز مالي متبقٍ لنفس المالك. SQLite لا يثبت سلوك قفل MySQL.
