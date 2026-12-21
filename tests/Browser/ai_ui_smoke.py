"""Fixture-only AI UI checks against compiled Vite assets.

Run npm run build first; requires Playwright and local Chromium. Every browser
request is intercepted; there is no actual backend, provider, or credential.
Optional MAS_SMOKE_CHROMIUM points to a local Chromium executable.
"""
import copy
import json
from os import environ
from pathlib import Path
from urllib.parse import urlparse
from playwright.sync_api import sync_playwright, expect

root = Path(__file__).resolve().parents[2]
public = root / 'public/build'
assets = json.loads((public / 'manifest.json').read_text())['resources/js/app.tsx']

base = dict(component='Dashboard', url='/?conversation=1', version='fixture', clearHistory=False, encryptHistory=False, props={
    'conversations':[{'id':1,'title':'خطة التسويق'}],
    'activeConversation':{'id':1, 'title':'خطة التسويق', 'messages':[], 'tasks':[
        {'id':1,'run_id':1,'department':'CMO','status':'completed','summary':'خطة محاكاة','skill_key':'mock.plan','skill_version':'1.0.0','ai_mode':'mock','ai_provider':None,'ai_model':None,'run_status':'completed','run_error':None},
        {'id':2,'run_id':2,'department':'CMO','status':'completed','summary':'خطة','skill_key':'ai.plan','skill_version':'1','ai_mode':'ai','ai_provider':'openai','ai_model':'fixture-model','run_status':'failed','run_error':'تعذر استكمال الطلب','result':'نتيجة تخطيط آمنة'},
        {'id':3,'run_id':2,'department':'Writer','status':'queued','summary':'الكتابة','skill_key':'ai.writer','skill_version':'1','ai_mode':'ai','ai_provider':'openai','ai_model':'fixture-model','run_status':'failed','run_error':'تعذر استكمال الطلب'},
    ],'drafts':[
        {'id':1, 'run_id':1,'revision':1,'content':'مسودة تجريبية','created_at':'2026-12-20T10:00:00Z','status':'pending','ai_mode':'mock','ai_provider':None,'ai_model':None},
        {'id':2, 'run_id':3,'revision':1,'content':'مسودة مولدة','created_at':'2026-12-20T10:01:00Z','status':'pending','ai_mode':'ai','ai_provider':'openai','ai_model':'fixture-model'}
    ]},
    'auth':{'user':{'id':1,'name':'مالك'}},
    'mode':'ai','ai':{'configured':True,'provider':'openai','model':'fixture-model','settings_version':'fixture-settings-version'},
    'brand': {'profile':'ملف مهني تجريبي','companies':'','products':'','positioning':'','tone':'','avoid':'','approved_facts':'','share_with_ai':True,'revision':4,'updated_at':None},
    'providerSettings': {'enabled': True,'revision':3,'has_key':True,'model':'fixture-model','provider':'openai','monthly_request_limit':10,'monthly_budget_cents':100,'per_request_cents':10,'server_allows_live':True,'source':'owner','usage':{'month':'2026-12','attempts':2,'reserved_cents':20,'remaining_attempts':8,'remaining_cents':80}},
    'flash':{}, 'errors':{},
})
with sync_playwright() as p:
    options = {'headless': True, 'args': ['--disable-dev-shm-usage']}
    if environ.get('MAS_SMOKE_CHROMIUM'):
        options['executable_path'] = environ['MAS_SMOKE_CHROMIUM']
    browser = p.chromium.launch(**options)
    for ready in [False, True]:
        fixture=copy.deepcopy(base)
        fixture['props']['ai']['configured']=ready
        fixture['props']['linkedin'] = dict(configured=ready,connected=ready,expired=False,name='Fixture Member' if ready else None,expires_at=None)
        errors=[]
        submits=[]
        refresh=[]
        page=browser.new_page(viewport={'width':1440,'height':900})
        page.on('pageerror',lambda e:errors.append(str(e)))
        def route(r):
            req=r.request; path=urlparse(req.url).path
            # Strict virtual host only, no provider or real server. Every request is intercepted.
            assert urlparse(req.url).hostname == '127.0.0.1', req.url
            if path.startswith('/build/assets/'):
                file=public/'assets'/Path(path).name
                r.fulfill(body=file.read_bytes(),content_type='text/javascript' if file.suffix=='.js' else 'text/css')
            elif req.method=='POST':
                submits.append((path, req.post_data_json))
                updated = copy.deepcopy(fixture)
                if path == '/settings/provider':
                    updated['props']['errors'] = {'api_key': 'INVALID_KEY'}
                elif req.post_data_json.get('intent') == 'status':
                    updated['props']['activeConversation']['messages'] = [
                        {'id': 10, 'role':'owner','content':'حالة العمل','created_at':'2026-12-20T10:00:00Z','source':'local','intent':'status'},
                        {'id': 11, 'role':'cmo','content':'حالة المساحة المحلية','created_at':'2026-12-20T10:00:01Z','source':'local','intent':'status'},
                    ]
                else:
                    updated['props']['ai']['model'] = 'updated-model'
                    updated['props']['ai']['settings_version'] = 'updated-settings-version'
                    updated['props']['errors'] = {'expected_settings_version': 'STALE_SETTINGS_VERSION'}
                r.fulfill(status=200,content_type='application/json',headers={'X-Inertia':'true'},body=json.dumps(updated))
            elif req.headers.get('x-inertia'):
                refresh.append(req.url)
                r.fulfill(status=200,content_type='application/json',headers={'X-Inertia':'true'},body=json.dumps(fixture))
            elif path=='/':
                html='<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">' + ''.join(f'<link rel="stylesheet" href="/build/{css}">' for css in assets['css']) + f'<script type="module" src="/build/{assets["file"]}"></script></head><body><script data-page="app" type="application/json">{json.dumps(fixture)}</script><div id="app"></div></body></html>'
                r.fulfill(status=200,body=html,content_type='text/html')
            else:
                r.abort()
        page.route('**/*',route)
        page.goto('http://127.0.0.1:8888/?conversation=1',wait_until='networkidle')
        expect(page.get_by_role('heading',name='خطة التسويق')).to_be_visible()
        expect(page.locator('.execution-badge')).to_have_text('ذكاء اصطناعي مهيأ' if ready else 'الذكاء الاصطناعي غير مهيأ')
        # Mixed provenance within one conversation; old mock cannot be mislabeled as AI.
        expect(page.locator('.run-task-group').nth(0).locator('.result-provenance')).to_have_text('محاكاة')
        expect(page.locator('.run-task-group').nth(1).locator('.result-provenance')).to_contain_text('openai / fixture-model')
        expect(page.get_by_role('article',name='مسودة منشور تجريبي').locator('.result-provenance')).to_have_text('محاكاة')
        ai_draft = page.get_by_role('article',name='مسودة منشور بالذكاء الاصطناعي')
        expect(ai_draft.locator('.result-provenance')).to_contain_text('openai / fixture-model')
        expect(ai_draft.get_by_role('button',name='موافقة')).to_be_visible()
        expect(ai_draft.get_by_role('button',name='تنفيذ نشر تجريبي')).to_have_count(0)
        expect(page.get_by_text('تعذر استكمال الطلب')).to_be_visible()
        page.get_by_text('عرض النتيجة').click()
        expect(page.get_by_text('نتيجة تخطيط آمنة')).to_be_visible()
        page.locator('#request-intent').select_option('content')
        page.locator('#message').fill('نص طلب')
        if ready:
            expect(page.locator('.composer-notice')).to_contain_text('openai / fixture-model')
            expect(page.locator('.composer-notice')).to_contain_text('وذاكرة علامتك التي وافقت على مشاركتها')
            page.get_by_role('button',name='إرسال الرسالة').click()
            page.wait_for_timeout(250)
            assert submits == [('/conversations/1/messages', {'content':'نص طلب','intent':'content','expected_mode':'ai','expected_provider':'openai','expected_model':'fixture-model','expected_settings_version':'fixture-settings-version','expected_brand_revision':4})], submits
            expect(page.get_by_text('تغيرت إعدادات المعالجة أو تعذّر التحقق منها.',exact=False)).to_be_visible()
            expect(page.locator('.composer-notice')).to_contain_text('updated-model')
            expect(page.locator('#message')).to_have_value('نص طلب')
        else:
            expect(page.get_by_role('button',name='إرسال الرسالة')).to_be_disabled()
            page.locator('#message').press('Enter')
            page.wait_for_timeout(300)
            assert not submits
            page.locator('#request-intent').select_option('auto')
            expect(page.get_by_role('button',name='إرسال الرسالة')).to_be_enabled()
        page.locator('#request-intent').select_option('dialogue')
        send = page.get_by_role('button',name='إرسال الرسالة')
        expect(send).to_be_disabled()
        if ready:
            consent = page.locator('.composer-notice input')
            consent.check()
            expect(send).to_be_enabled()
            send.click()
            expect(consent).not_to_be_checked()
            assert submits[-1][1]['dialogue_consent'] is True
            assert submits[-1][1]['intent'] == 'dialogue'
        # Explicit local commands stay usable without a ready provider or disclosure.
        page.locator('#request-intent').select_option('status')
        page.locator('#message').fill('حالة العمل')
        expect(page.locator('.composer-notice')).to_have_count(0)
        page.get_by_role('button',name='إرسال الرسالة').click()
        expect(page.get_by_text('محلي · متابعة العمل')).to_be_visible()
        assert submits[-1][1]['intent'] == 'status', submits
        expect(page.locator('#message')).to_have_value('')
        page.get_by_role('button',name='إعدادات الوكالة').click()
        dialog = page.get_by_role('dialog',name='إعدادات الوكالة')
        expect(dialog.locator('#brand-profile')).to_have_value('ملف مهني تجريبي')
        dialog.get_by_role('button',name='LinkedIn').click()
        if ready:
            expect(dialog.get_by_text('Fixture Member')).to_be_visible()
            page.once('dialog',lambda d:d.dismiss())
            dialog.get_by_text('حذف الربط المحلي').click()
            assert not any(path.startswith('/linkedin/') for path, _ in submits)
        else:
            expect(dialog.get_by_text('يلزم إعداد تطبيق',exact=False)).to_be_visible()
        dialog.get_by_role('button',name='مزوّد الذكاء الاصطناعي').click()
        expect(dialog.locator('.provider-metrics')).to_contain_text('$0.20')
        dialog.locator('#key-action').select_option('replace')
        fake_key = 'fixture-invalid-key-only'
        dialog.locator('#api-key').fill(fake_key)
        dialog.get_by_role('button',name='حفظ إعدادات المزوّد').click()
        expect(dialog.get_by_text('تعذّر التحقق من المفتاح أو حفظه.',exact=False)).to_be_visible()
        expect(dialog.locator('#api-key')).to_have_value('')
        expect(dialog.get_by_role('button',name='حفظ إعدادات المزوّد')).to_be_disabled()
        assert submits[-1][0] == '/settings/provider'
        assert submits[-1][1]['api_key'] == fake_key
        assert submits[-1][1]['expected_revision'] == 3
        assert fake_key not in page.content(), 'Secret embedded in page markup'
        dialog.get_by_role('button',name='إغلاق إعدادات الوكالة').click()
        page.wait_for_timeout(2700)
        assert not refresh, 'Terminal run still polls: '+repr(refresh)
        for width in [390,320]:
            page.set_viewport_size({'width':width,'height':844})
            page.wait_for_timeout(100)
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth+2'), f'Overflow at {width}'
        assert not errors,errors
        page.close()
    browser.close()
print('PASS UI fixture: configured/unconfigured, local routing, pinned AI/brand revisions, mixed provenance, terminal stop polling, stale settings feedback, owner approval, provider usage, write-only fake key error clearing, mobile 390/320')
