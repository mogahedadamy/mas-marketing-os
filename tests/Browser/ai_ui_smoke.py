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
    'mode':'ai','ai':{'configured':True,'provider':'openai','model':'fixture-model'},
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
                submits.append(req.post_data_json)
                updated = copy.deepcopy(fixture)
                updated['props']['ai']['model'] = 'updated-model'
                updated['props']['errors'] = {'expected_model': 'STALE_MODEL'}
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
        page.locator('#message').fill('نص طلب')
        if ready:
            expect(page.locator('.composer-notice')).to_contain_text('openai / fixture-model')
            page.get_by_role('button',name='إرسال الرسالة').click()
            page.wait_for_timeout(250)
            assert submits == [{'content':'نص طلب','expected_mode':'ai','expected_provider':'openai','expected_model':'fixture-model'}], submits
            expect(page.get_by_text('تغيرت إعدادات المعالجة أو تعذّر التحقق منها.',exact=False)).to_be_visible()
            expect(page.locator('.composer-notice')).to_contain_text('updated-model')
            expect(page.locator('#message')).to_have_value('نص طلب')
        else:
            expect(page.get_by_role('button',name='إرسال الرسالة')).to_be_disabled()
            page.locator('#message').press('Enter')
            page.wait_for_timeout(300)
            assert not submits
        page.wait_for_timeout(2700)
        assert not refresh, 'Terminal run still polls: '+repr(refresh)
        for width in [390,320]:
            page.set_viewport_size({'width':width,'height':844})
            page.wait_for_timeout(100)
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth+2'), f'Overflow at {width}'
        assert not errors,errors
        page.close()
    browser.close()
print('PASS UI fixture: configured/unconfigured, explicit expected route data, mixed provenance, terminal stop polling, stale configuration feedback, human approval, result disclosure, mobile 390/320')
