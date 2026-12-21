import { useForm } from '@inertiajs/react';
import { AlertCircle, KeyRound, LoaderCircle, Save } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import type { ProviderSettings as Settings } from '../../types/settings';
import { ProviderBudgetFields, ProviderUsageSummary } from './ProviderBudget';

type KeyAction = 'keep' | 'replace' | 'remove';
type ProviderPayload = Pick<Settings, 'enabled' | 'monthly_request_limit' | 'monthly_budget_cents' | 'per_request_cents'> & {
    model: string;
    expected_revision: number;
    key_action: KeyAction;
};

function payload(settings: Settings): ProviderPayload {
    return { enabled: settings.enabled, model: settings.model ?? '', monthly_request_limit: settings.monthly_request_limit,
        monthly_budget_cents: settings.monthly_budget_cents, per_request_cents: settings.per_request_cents, expected_revision: settings.revision, key_action: 'keep' };
}

export function ProviderSettings({ settings }: { settings: Settings }) {
    const form = useForm<ProviderPayload>(payload(settings));
    // The key is intentionally separate from Inertia form data, and is cleared on every request completion.
    const [key, setKey] = useState('');
    const errors = form.errors as Record<string, string | undefined>;
    const chooseKeyAction = (action: KeyAction) => {
        setKey('');
        form.clearErrors('key_action');
        form.setData((data) => ({ ...data, key_action: action, enabled: action === 'remove' ? false : data.enabled }));
    };
    function save(event: FormEvent) {
        event.preventDefault();
        if (form.processing || (form.data.key_action === 'replace' && !key.trim())) return;
        form.transform((data) => ({ ...data, model: data.model.trim() || null, ...(data.key_action === 'replace' ? { api_key: key } : {}) }));
        form.post('/settings/provider', {
            preserveScroll: true,
            onSuccess: (page) => {
                const saved = page.props.providerSettings as Settings | undefined;
                if (saved) {
                    form.setData(payload(saved));
                    form.setDefaults(payload(saved));
                }
            },
            onFinish: () => {
                setKey('');
                // Drop the closure holding the one-time key as well.
                form.transform((data) => data);
            },
        });
        setKey('');
    }

    const gate = settings.server_allows_live;
    return (
        <form className="settings-form" onSubmit={save} autoComplete="off">
            <div className={`provider-gate ${gate ? 'allowed' : 'blocked'}`}>
                <AlertCircle size={18} aria-hidden="true" />
                <div><strong>{gate ? 'الخادم يسمح بإعداد التشغيل الفعلي' : 'التشغيل الفعلي غير مسموح من الخادم'}</strong>
                    <p>{gate ? 'لا يكفي سماح الخادم وحده؛ يعتمد التنفيذ على مفتاح ونموذج وحدود صالحة وإذن المالك.'
                        : 'تستطيع تجهيز الإعدادات، لكن لا يُجرى اتصال مدفوع بالمزود في وضع المحاكاة.'}</p></div>
            </div>
            <ProviderUsageSummary usage={settings.usage} />
            <fieldset className="settings-fieldset">
                <legend>المزوّد والنموذج</legend>
                <div className="settings-fields">
                    <div className="settings-field">
                        <label htmlFor="provider-name">المزوّد المدعوم</label>
                        <input id="provider-name" value="OpenAI" dir="ltr" readOnly />
                    </div>
                    <div className="settings-field">
                        <label htmlFor="provider-model">معرّف النموذج</label>
                        <input id="provider-model" value={form.data.model} maxLength={100} dir="ltr" placeholder="Model ID"
                            onChange={(event) => form.setData('model', event.target.value)} disabled={form.processing} required={form.data.enabled} aria-invalid={!!errors.model} />
                        {errors.model && <p className="form-error" role="alert">{errors.model}</p>}
                    </div>
                </div>
                <div className="settings-key-section">
                    {settings.source === 'legacy' && <p className="settings-description">حفظ إعداد مستقل لهذه المساحة لا ينسخ مفتاح الخادم إليها. اختر إضافة مفتاح مستقل إذا أردت تفعيل إعداد المالك.</p>}
                    <p className="settings-inline-note"><KeyRound size={16} aria-hidden="true" />
                        {settings.has_key ? (settings.source === 'legacy' ? 'مفتاح مضبوط من الخادم، لا يمكن عرضه.' : 'يوجد مفتاح محفوظ، لا يمكن عرضه.') : 'لم يُحفظ مفتاح لهذه المساحة.'}
                    </p>
                    <div className="settings-field">
                        <label htmlFor="key-action">إجراء مفتاح API</label>
                        <select id="key-action" value={form.data.key_action} disabled={form.processing}
                            onChange={(event) => chooseKeyAction(event.target.value as KeyAction)}>
                            <option value="keep">لا تغيير</option>
                            <option value="replace">{settings.has_key && settings.source === 'owner' ? 'استبدال المفتاح' : 'إضافة مفتاح'}</option>
                            {settings.has_key && settings.source === 'owner' && <option value="remove">حذف المفتاح وإيقاف المزود</option>}
                        </select>
                        {errors.key_action && <p className="form-error" role="alert">{errors.key_action}</p>}
                    </div>
                    {form.data.key_action === 'replace' && <div className="settings-field">
                        <label htmlFor="api-key">المفتاح الجديد</label>
                        <input id="api-key" type="password" autoComplete="new-password" dir="ltr" value={key}
                            maxLength={512} required disabled={form.processing} onChange={(event) => setKey(event.target.value)} aria-invalid={!!errors.api_key} />
                        <small>حقل للكتابة فقط. لن يُعرض المفتاح بعد الحفظ.</small>
                    </div>}
                    {form.data.key_action === 'remove' && <p className="settings-description">سيُحذف المفتاح من إعداد المالك ويُوقف المزود عند الحفظ.</p>}
                    {errors.api_key && <p className="form-error" role="alert">تعذّر التحقق من المفتاح أو حفظه. إذا اخترت استبداله، أدخله مجددًا.</p>}
                </div>
            </fieldset>
            <ProviderBudgetFields values={form.data} errors={form.errors} disabled={form.processing}
                onChange={(field, value) => form.setData(field, value)} />
            <label className="settings-checkbox">
                <input type="checkbox" checked={form.data.enabled} disabled={form.processing || form.data.key_action === 'remove'}
                    onChange={(event) => form.setData('enabled', event.target.checked)} />
                <span><strong>السماح للمزوّد بمعالجة طلبات المحتوى</strong>
                    <small>طلب تفعيل اختياري عند سماح الخادم. لا ينشر النظام أي شيء على منصة اجتماعية.</small></span>
            </label>
            {errors.expected_revision && <p className="form-error" role="alert">تغيّر إعداد المزوّد. حدّث الصفحة وراجع الإعداد قبل الحفظ مرة أخرى.</p>}
            {errors.enabled && <p className="form-error" role="alert">{errors.enabled}</p>}
            {form.recentlySuccessful && <p className="settings-success" role="status">تم حفظ إعدادات المزوّد.</p>}
            <div className="settings-save">
                <button type="submit" className="button primary" disabled={form.processing || (form.data.key_action === 'replace' && !key.trim())}>
                    {form.processing ? <LoaderCircle size={16} className="spinner" /> : <Save size={16} />} حفظ إعدادات المزوّد
                </button>
            </div>
        </form>
    );
}
