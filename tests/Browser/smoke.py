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

    page.goto(BASE + "/login", wait_until="networkidle")
    expect(page.get_by_role("heading", name="أهلًا بعودتك")).to_be_visible()
    page.locator("#email").fill(EMAIL)
    page.locator("#password").fill(PASSWORD)
    page.get_by_role("button", name="تسجيل الدخول").click()
    previous_conversation = conversation_id(page.url)
    page.get_by_role("button", name="محادثة جديدة").click()
    page.wait_for_url(lambda url: bool(conversation_id(url)) and conversation_id(url) != previous_conversation)
    new_conversation = conversation_id(page.url)
    expect(page.locator(".history-link.is-active")).to_have_attribute("href", f"/?conversation={new_conversation}")
    expect(page.get_by_role("heading", name="معك مدير وكالة MAS")).to_be_visible()

    page.locator("#message").fill("اختبار داخلي لرحلة بناء علامة مؤسس تقني")
    page.get_by_role("button", name="إرسال الرسالة").click()
    draft = page.get_by_role("article", name="مسودة منشور تجريبي").first
    expect(draft).to_be_visible(timeout=25000)
    expect(draft.get_by_text("بانتظار الموافقة")).to_be_visible()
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
    browser.close()

print("PASS browser smoke: auth, conversation isolation, queue, approval, mock publish, mobile menu, logout/back")
