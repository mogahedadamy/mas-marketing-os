import { useForm } from '@inertiajs/react';
import { AlertCircle, KeyRound, LoaderCircle, Save } from 'lucide-react';
import { useMemo, useState, type FormEvent } from 'react';
import {
    defaultProviders,
    type ProviderId,
    type ProviderModelOption,
    type ProviderSettings as Settings,
} from '../../types/settings';
import { ModelPicker } from './ModelPicker';
import { ProviderBudgetFields, ProviderUsageSummary } from './ProviderBudget';

type KeyAction = 'keep' | 'replace' | 'remove';
type ProviderPayload = Pick<Settings, 'enabled' | 'provider' | 'monthly_request_limit' | 'monthly_budget_cents' | 'per_request_cents'> & {
    model: string;
    expected_revision: number;
    key_action: KeyAction;
};

function payload(settings: Settings): ProviderPayload {
    return {
        enabled: settings.enabled,
        provider: settings.provider ?? 'openai',
        model: settings.model ?? '',
        monthly_request_limit: settings.monthly_request_limit,
        monthly_budget_cents: settings.monthly_budget_cents,
        per_request_cents: settings.per_request_cents,
        expected_revision: settings.revision,
        key_action: 'keep',
    };
}

function readCsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
}

export function ProviderSettings({ settings }: { settings: Settings }) {
    const providers = settings.providers && settings.providers.length > 0 ? settings.providers : defaultProviders;
    const form = useForm<ProviderPayload>(payload(settings));
    // The key is intentionally separate from Inertia form data, and is cleared on every request completion.
    const [key, setKey] = useState('');
    const [discoveredModels, setDiscoveredModels] = useState<ProviderModelOption[] | null>(null);
    const [discoverySource, setDiscoverySource] = useState<'live' | 'fallback'>('fallback');
    const [discoveryMessage, setDiscoveryMessage] = useState<string | null>(null);
    const [discoveryError, setDiscoveryError] = useState<string | null>(null);
    const [discovering, setDiscovering] = useState(false);

    const activeCatalog = useMemo(
        () => providers.find((item) => item.id === form.data.provider) ?? providers[0],
        [providers, form.data.provider],
    );
    const modelOptions = discoveredModels ?? activeCatalog.fallback_models;
    const errors = form.errors as Record<string, string | undefined>;

    const chooseProvider = (nextProvider: ProviderId) => {
        setDiscoveredModels(null);
        setDiscoverySource('fallback');
        setDiscoveryMessage(null);
        setDiscoveryError(null);
        form.clearErrors('provider', 'model');
        form.clearErrors('api_key' as keyof ProviderPayload);
        const nextCatalog = providers.find((item) => item.id === nextProvider);
        const switchedAwayFromSaved = settings.has_key && settings.source === 'owner' && nextProvider !== settings.provider;
        form.setData((data) => ({
            ...data,
            provider: nextProvider,
            key_action: switchedAwayFromSaved ? 'replace' : data.key_action,
            model: nextProvider === settings.provider ? (settings.model ?? '') : (nextCatalog?.fallback_models[0]?.id ?? ''),
        }));
    };

    const chooseKeyAction = (action: KeyAction) => {
        setKey('');
        setDiscoveryError(null);
        form.clearErrors('key_action');
        form.setData((data) => ({ ...data, key_action: action, enabled: action === 'remove' ? false : data.enabled }));
    };

    async function discoverModels() {
        if (discovering || form.processing) return;
        setDiscovering(true);
        setDiscoveryError(null);
        setDiscoveryMessage(null);
        try {
            const response = await fetch('/settings/provider/models', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': readCsrfToken() },
                body: JSON.stringify({
                    provider: form.data.provider,
                    ...(form.data.key_action === 'replace' && key.trim() ? { api_key: key.trim() } : {}),
                }),
            });
            const body = await response.json().catch(() => ({}));
            if (!response.ok) {
                setDiscoveryError(typeof body.message === 'string' ? body.message : 'تعذّر جلب النماذج من المزوّد.');
                return;
            }
            const list = Array.isArray(body.models) ? (body.models as ProviderModelOption[]) : activeCatalog.fallback_models;
            setDiscoveredModels(list);
            setDiscoverySource(body.source === 'live' ? 'live' : 'fallback');
            setDiscoveryMessage(typeof body.message === 'string' ? body.message : null);
            if (!form.data.model.trim() && list.length > 0) form.setData('model', list[0].id);
        } catch {
            setDiscoveryError('تعذّر الاتصال بالخادم لجلب النماذج.');
        } finally {
            setDiscovering(false);
        }
    }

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
                <div>
                    <strong>{gate ? 'الخادم يسمح بإعداد التشغيل الفعلي' : 'التشغيل الفعلي غير مسموح من الخادم'}</strong>
                    <p>{gate ? 'لا يكفي سماح الخادم وحده؛ يعتمد التنفيذ على مفتاح ونموذج وحدود صالحة وإذن المالك.'
                        : 'تستطيع تجهيز الإعدادات، لكن لا يُجرى اتصال مدفوع بالمزود في وضع المحاكاة.'}</p>
                </div>
            </div>
            <ProviderUsageSummary usage={settings.usage} />
            <fieldset className="settings-fieldset">
                <legend>المزوّد والنموذج</legend>
                <div className="settings-fields provider-main-fields">
                    <div className="settings-field">
                        <label htmlFor="provider-select">مزوّد الذكاء الاصطناعي</label>
                        <select
                            id="provider-select"
                            value={form.data.provider}
                            disabled={form.processing}
                            onChange={(event) => chooseProvider(event.target.value as ProviderId)}
                        >
                            {providers.map((item) => (
                                <option key={item.id} value={item.id}>{item.label}</option>
                            ))}
                        </select>
                        {errors.provider && <p className="form-error" role="alert">{errors.provider}</p>}
                    </div>
                    <ModelPicker
                        value={form.data.model}
                        options={modelOptions}
                        source={discoverySource}
                        statusMessage={discoveryMessage}
                        error={errors.model ?? discoveryError ?? undefined}
                        loading={discovering}
                        disabled={form.processing}
                        required={form.data.enabled}
                        onChange={(value) => form.setData('model', value)}
                        onDiscover={discoverModels}
                    />
                </div>
                <div className="settings-key-section">
                    {settings.source === 'legacy' && <p className="settings-description">حفظ إعداد مستقل لهذه المساحة لا ينسخ مفتاح الخادم إليها. اختر إضافة مفتاح مستقل إذا أردت تفعيل إعداد المالك.</p>}
                    <p className="settings-inline-note">
                        <KeyRound size={16} aria-hidden="true" />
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
                        <label htmlFor="api-key">المفتاح الجديد ({activeCatalog.label})</label>
                        <input id="api-key" type="password" autoComplete="new-password" dir="ltr" value={key}
                            placeholder={activeCatalog.key_placeholder}
                            maxLength={512} required disabled={form.processing} onChange={(event) => setKey(event.target.value)} aria-invalid={!!errors.api_key} />
                        <small>حقل للكتابة فقط. يمكنك الضغط على «جلب النماذج تلقائيًا» بعد لصق المفتاح لاكتشاف النماذج المتاحة مباشرة.</small>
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
