"""Isolated Chromium checks for LI-02 publishing, scheduling, kill switch, capabilities, and analytics UI.

Runs against an isolated loopback Laravel mock instance with real worker and SQLite DB.
Verifies desktop (1440px) and mobile (390px, 320px) layouts with zero horizontal overflow.
"""
from os import environ
from urllib.parse import urlparse
from playwright.sync_api import expect, sync_playwright

BASE = environ.get("MAS_SMOKE_URL", "http://127.0.0.1:8767").rstrip("/")
assert urlparse(BASE).hostname in {"127.0.0.1", "localhost", "::1"}, "Loopback mock test only"
EMAIL = environ["MAS_SMOKE_EMAIL"]
PASSWORD = environ["MAS_SMOKE_PASSWORD"]

with sync_playwright() as p:
    options = {"headless": True, "args": ["--disable-dev-shm-usage"]}
    if environ.get("MAS_SMOKE_CHROMIUM"):
        options["executable_path"] = environ["MAS_SMOKE_CHROMIUM"]
    browser = p.chromium.launch(**options)
    page = browser.new_page(viewport={"width": 1440, "height": 900})
    errors = []
    page.on("pageerror", lambda err: errors.append(str(err)))
    page.route("**/*", lambda route: route.continue_() if urlparse(route.request.url).netloc == urlparse(BASE).netloc else route.abort())

    # 1. Sign in
    page.goto(BASE + "/login", wait_until="networkidle")
    page.get_by_label("البريد الإلكتروني").fill(EMAIL)
    page.get_by_label("كلمة المرور").fill(PASSWORD)
    page.get_by_role("button", name="دخول").click()
    expect(page.get_by_role("heading", name="متابعة العمل")).to_be_visible()

    def responsive(name):
        for width in (320, 390, 1440):
            page.set_viewport_size({"width": width, "height": 900})
            if name != "health":
                page.get_by_text("تنزيل PDF للمراجعة").first.evaluate("el => el.scrollIntoView({block: 'center'})")
            page.wait_for_timeout(150)
            assert page.evaluate("document.documentElement.scrollWidth <= innerWidth + 1"), (name, width)
            if environ.get("MAS_LI03_CAPTURE"):
                page.screenshot(path=f"{environ['MAS_LI03_CAPTURE']}/{name}-{width}.png")

    # 2. Check LinkedIn capability matrix & Global Kill Switch in settings
    page.get_by_role("button", name="إعدادات الوكالة").click()
    page.get_by_role("button", name="LinkedIn").click()
    expect(page.get_by_text("مصفوفة صلاحيات LinkedIn")).to_be_visible()
    expect(page.get_by_text("نشر منشور نصي رسمي")).to_be_visible()
    expect(page.get_by_text("الأتمتة الجماعية أو التحايل على القيود")).to_be_visible()

    expect(page.get_by_text("صحة اتصال LinkedIn", exact=True)).to_be_visible()
    responsive("health")
    page.get_by_role("button", name="الأمان والنشر").click()
    expect(page.get_by_text("جاهزية التشغيل والاستضافة")).to_be_visible()
    page.get_by_label("سبب الإيقاف (اختياري)").fill("اختبار الإيقاف الفوري")
    page.get_by_role("button", name="تفعيل الإيقاف الفوري لكل العمليات الخارجية").click()
    page.get_by_role("button", name="إغلاق إعدادات الوكالة").click()
    expect(page.get_by_text("مفتاح الإيقاف العام مفعّل")).to_be_visible()
    page.get_by_role("button", name="استئناف العمليات").click()
    expect(page.get_by_text("مفتاح الإيقاف العام مفعّل")).to_have_count(0)

    # 3. Create conversation & mock draft, edit to schedule, approve, schedule, cancel, and manual copy
    page.get_by_role("button", name="محادثة جديدة").click()
    page.locator("#message").fill("اكتب منشور LinkedIn عن هندسة الأنظمة")
    page.get_by_role("button", name="إرسال الرسالة").click()
    expect(page.get_by_text("مسودة منشور · نسخة 1")).to_be_visible(timeout=15000)

    page.get_by_role("button", name="تعديل / جدولة").click()
    page.get_by_label("ملف جديد").set_input_files({
        "name": "demo.pdf", "mimeType": "application/pdf", "buffer": b"%PDF-1.4\n%%EOF"
    })
    page.get_by_role("button", name="حفظ في المكتبة").click()
    page.get_by_label("اختيار من المكتبة").select_option(index=1, timeout=5000)
    responsive("editor")
    page.get_by_label("نص المنشور").fill("مسودة معدّلة للنسخة الثانية جاهزة للجدولة على LinkedIn.")
    page.get_by_label("موعد الجدولة", exact=False).fill("2027-06-15T14:30")
    page.get_by_role("button", name="حفظ كنسخة جديدة").click()
    expect(page.get_by_text("مسودة منشور · نسخة 2")).to_be_visible()

    expect(page.get_by_text("تنزيل PDF للمراجعة")).to_be_visible()
    responsive("preview")
    page.get_by_role("button", name="موافقة").click()
    expect(page.get_by_text("بصمة الموافقة:")).to_be_visible()
    page.get_by_role("button", name="تأكيد الجدولة للنسخة المعتمدة").click()
    expect(page.get_by_text("سجل النشر والجدولة")).to_be_visible()
    page.get_by_text("تقويم المحتوى", exact=True).click()
    expect(page.get_by_role("button", name="إلغاء الجدولة")).to_be_visible()
    page.get_by_role("button", name="إلغاء الجدولة").click()
    expect(page.get_by_text("ملغى")).to_be_visible()

    page.get_by_role("button", name="نسخ للنشر اليدوي").click()
    expect(page.get_by_text("سُجّل النسخ اليدوي")).to_be_visible()

    # 4. Verify Analytics unavailable honesty & Audit Logs
    page.get_by_text("أساس التحليلات").click()
    expect(page.get_by_text("لا يُحوّل إلى أصفار أو أرقام وهمية")).to_be_visible()
    page.get_by_text("سجل التدقيق", exact=True).click()
    expect(page.get_by_text("publication.manual_copied").first).to_be_visible()

    # 5. Verify mobile viewports (390px and 320px) have zero horizontal overflow
    for width in (390, 320):
        page.set_viewport_size({"width": width, "height": 800})
        overflow = page.evaluate("() => document.documentElement.scrollWidth - document.documentElement.clientWidth")
        assert overflow <= 1, f"Horizontal overflow detected at {width}px: {overflow}px"

    assert errors == [], f"Unexpected page errors: {errors}"
    browser.close()
    print("PASS LI-02 browser smoke: capabilities, kill switch, versioning, schedule/cancel, manual copy, analytics/audit, 1440/390/320px zero overflow")
