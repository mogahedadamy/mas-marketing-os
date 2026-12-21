"""Run only against an isolated, loopback FOUNDATION-01 mock instance.

Requires Python Playwright and a supported local Chromium browser. The fixture
owner must be provisioned in the disposable test database before running.
"""
from os import environ
from urllib.parse import parse_qs, urlparse

from playwright.sync_api import expect, sync_playwright

BASE = environ.get("MAS_SMOKE_URL", "http://127.0.0.1:8766").rstrip("/")
assert urlparse(BASE).hostname in {"127.0.0.1", "localhost", "::1"}, "Loopback mock test only"
EMAIL = environ["MAS_SMOKE_EMAIL"]
PASSWORD = environ["MAS_SMOKE_PASSWORD"]


def conversation_id(url):
    return parse_qs(urlparse(url).query).get("conversation", [""])[0]


with sync_playwright() as p:
    options = {"headless": True, "args": ["--disable-dev-shm-usage"]}
    if environ.get("MAS_SMOKE_CHROMIUM"):
        options["executable_path"] = environ["MAS_SMOKE_CHROMIUM"]
    browser = p.chromium.launch(**options)
    page = browser.new_page(viewport={"width": 1440, "height": 900})
    errors = []
    page.on("pageerror", lambda error: errors.append(str(error)))
    # Every browser request remains confined to the isolated test instance.
    external_requests = []
    def route(request_route):
        if urlparse(request_route.request.url).netloc != urlparse(BASE).netloc:
            external_requests.append(request_route.request.url)
            request_route.abort()
        else:
            request_route.continue_()
    page.route("**/*", route)

    page.goto(BASE + "/login", wait_until="networkidle")
    expect(page.get_by_role("heading", name="أهلًا بعودتك")).to_be_visible()
    page.locator("#email").fill(EMAIL)
    page.locator("#password").fill(PASSWORD)
    page.get_by_role("button", name="تسجيل الدخول").click()
    expect(page.locator(".execution-badge")).to_have_text("بيئة محاكاة")
    previous_conversation = conversation_id(page.url)
    page.get_by_role("button", name="محادثة جديدة").click()
    page.wait_for_url(lambda url: bool(conversation_id(url)) and conversation_id(url) != previous_conversation)
    new_conversation = conversation_id(page.url)
    expect(page.locator(".history-link.is-active")).to_have_attribute("href", f"/?conversation={new_conversation}")
    expect(page.get_by_role("heading", name="معك مدير وكالة MAS")).to_be_visible()

    # The automatic route handles status locally, with no new draft or queued run.
    page.locator("#message").fill("حالة العمل")
    page.get_by_role("button", name="إرسال الرسالة").click()
    expect(page.get_by_text("محلي · متابعة العمل")).to_be_visible()
    expect(page.get_by_text("هذه حالة مساحة عملك المحلية فقط:", exact=False)).to_be_visible()
    expect(page.get_by_role("article", name="مسودة منشور تجريبي")).to_have_count(0)

    def send_local(text, result):
        page.locator("#message").fill(text)
        page.get_by_role("button", name="إرسال الرسالة").click()
        expect(page.locator(".agency-message .message-copy").last).to_contain_text(result)

    send_local("تذكر أن جمهوري أصحاب المتاجر", "حفظت الملاحظة")
    page.reload(wait_until="networkidle")
    page.locator(".thread-note summary").click()
    expect(page.locator(".thread-note")).to_contain_text("جمهوري أصحاب المتاجر")
    send_local("عايز حملة لزيادة المبيعات", "أصحاب المتاجر")
    send_local("خلّيها للمطورين", "تطوير البرمجيات")
    send_local("امسح الذاكرة", "مسحت ملاحظة")
    expect(page.locator(".thread-note")).not_to_contain_text("جمهوري أصحاب المتاجر")
    expect(page.locator(".owner-message").filter(has_text="جمهوري أصحاب المتاجر")).to_have_count(0)

    # Personal settings are persisted by real Laravel routes in Mock mode.
    page.get_by_role("button", name="إعدادات الوكالة").click()
    dialog = page.get_by_role("dialog", name="إعدادات الوكالة")
    expect(dialog).to_be_visible()
    profile = "اختبار المتصفح · هوية مؤسس تقني"
    dialog.locator("#brand-profile").fill(profile)
    expect(dialog.get_by_role("checkbox", name="السماح بإرسال ذاكرة العلامة إلى مزود الذكاء الاصطناعي", exact=False)).not_to_be_checked()
    dialog.get_by_role("button", name="حفظ ذاكرة العلامة").click()
    expect(dialog.get_by_text("تم حفظ ذاكرة العلامة.")).to_be_visible()
    dialog.get_by_role("button", name="مزوّد الذكاء الاصطناعي").click()
    expect(dialog.get_by_text("التشغيل الفعلي غير مسموح من الخادم")).to_be_visible()
    dialog.locator("#provider-model").fill("fixture-browser-model")
    dialog.locator("#key-action").select_option("replace")
    dialog.locator("#api-key").fill("fixture-browser-key-not-real")
    dialog.locator("#monthly_request_limit").fill("10")
    dialog.locator("#monthly_budget_cents").fill("100")
    dialog.locator("#per_request_cents").fill("10")
    # The redirect's Inertia response must never include the submitted fake key.
    with page.expect_response(lambda response: response.request.method == "GET"
            and response.request.headers.get("x-inertia") == "true") as saved_response:
        dialog.get_by_role("button", name="حفظ إعدادات المزوّد").click()
    assert "fixture-browser-key-not-real" not in saved_response.value.text()
    expect(dialog.get_by_text("تم حفظ إعدادات المزوّد.")).to_be_visible()
    expect(dialog.locator("#api-key")).to_have_count(0)
    expect(dialog.get_by_text("يوجد مفتاح محفوظ، لا يمكن عرضه.")).to_be_visible()
    assert "fixture-browser-key-not-real" not in page.content(), "Key rendered in page"
    dialog.get_by_role("button", name="إغلاق إعدادات الوكالة").click()
    page.reload(wait_until="networkidle")
    expect(page.locator(".execution-badge")).to_have_text("بيئة محاكاة")
    page.get_by_role("button", name="إعدادات الوكالة").click()
    expect(dialog.locator("#brand-profile")).to_have_value(profile)
    dialog.get_by_role("button", name="مزوّد الذكاء الاصطناعي").click()
    expect(dialog.locator("#provider-model")).to_have_value("fixture-browser-model")
    expect(dialog.locator("#monthly_request_limit")).to_have_value("10")
    expect(dialog.locator("#monthly_budget_cents")).to_have_value("100")
    expect(dialog.get_by_text("يوجد مفتاح محفوظ، لا يمكن عرضه.")).to_be_visible()
    assert "fixture-browser-key-not-real" not in page.content(), "Key rendered after reload"
    for width in [390, 320]:
        page.set_viewport_size({"width": width, "height": 844})
        page.wait_for_timeout(100)
        assert dialog.evaluate("e => e.scrollWidth <= e.clientWidth + 2"), f"Dialog overflows at {width}"
        assert dialog.locator(".settings-body").evaluate("e => e.scrollWidth <= e.clientWidth + 2"), f"Settings overflow at {width}"
        assert page.evaluate("document.documentElement.scrollWidth <= innerWidth + 2"), f"Workspace overflow at {width}"
        dialog.get_by_role("button", name="ذاكرة العلامة").click()
        expect(dialog.locator("#brand-profile")).to_have_value(profile)
        assert dialog.locator(".settings-body").evaluate("e => e.scrollWidth <= e.clientWidth + 2"), f"Brand settings overflow at {width}"
        dialog.get_by_role("button", name="مزوّد الذكاء الاصطناعي").click()
    page.set_viewport_size({"width":1440,"height":900})
    dialog.get_by_role("button", name="إغلاق إعدادات الوكالة").click()

    page.locator("#request-intent").select_option("content")
    page.locator("#message").fill("اختبار داخلي لرحلة بناء علامة مؤسس تقني")
    page.get_by_role("button", name="إرسال الرسالة").click()
    draft = page.get_by_role("article", name="مسودة منشور تجريبي").first
    expect(draft).to_be_visible(timeout=25000)
    expect(draft.get_by_text("بانتظار الموافقة")).to_be_visible()
    expect(draft.get_by_text(profile, exact=False)).to_be_visible()
    draft.get_by_role("button", name="موافقة").click()
    draft.get_by_role("button", name="تنفيذ نشر تجريبي").click()
    expect(draft.get_by_text("اكتملت المحاكاة")).to_be_visible(timeout=25000)
    expect(draft.get_by_text("تمت المحاكاة دون نشر خارجي.")).to_be_visible()

    page.set_viewport_size({"width": 390, "height": 844})
    page.wait_for_timeout(350)
    assert page.locator(".sidebar").bounding_box()["x"] >= 390, "Closed sidebar covers mobile content"
    page.get_by_role("button", name="فتح قائمة المحادثات").click()
    page.wait_for_timeout(300)
    assert page.locator(".sidebar").bounding_box()["x"] < 390
    page.get_by_role("button", name="إغلاق القائمة").last.click()
    page.wait_for_timeout(350)
    assert page.evaluate("document.documentElement.scrollWidth <= innerWidth + 2"), "Mobile horizontal overflow"

    page.set_viewport_size({"width": 1440, "height": 900})
    page.get_by_role("button", name="تسجيل الخروج").click()
    expect(page.get_by_role("heading", name="أهلًا بعودتك")).to_be_visible()
    page.go_back(wait_until="networkidle")
    expect(page.get_by_role("heading", name="أهلًا بعودتك")).to_be_visible()
    assert not errors, errors
    assert not external_requests, external_requests
    browser.close()

print("PASS browser smoke: auth, conversation creation, local auto intent, persistent brand/provider settings, write-only fake key, Mock context, real queue, approval, mock publish, mobile menu/settings 320/390, logout/back")
