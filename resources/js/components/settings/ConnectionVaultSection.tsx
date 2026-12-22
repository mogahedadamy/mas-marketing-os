import { router, useForm } from '@inertiajs/react';
import { KeyRound, LoaderCircle, Plus, Sparkles, Trash2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import type { ProviderConnectionItem } from '../../types/expansion';

const PROVIDER_TYPES = [
    { id: 'openai_compatible', label: 'مُوجّه مخصص (Token Router / OpenAI-Compatible)' },
    { id: 'openrouter', label: 'OpenRouter' },
    { id: 'openai', label: 'OpenAI' },
    { id: 'gemini', label: 'Google Gemini' },
    { id: 'anthropic', label: 'Anthropic Claude' },
    { id: 'groq', label: 'Groq' },
];

function readCsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
}

export function ConnectionVaultSection({ connections = [] }: { connections?: ProviderConnectionItem[] }) {
    const form = useForm({
        label: '',
        provider_type: 'openai_compatible',
        base_url: '',
        api_key: '',
        default_model: '',
    });
    const remove = useForm({});
    const [discoveringId, setDiscoveringId] = useState<number | null>(null);
    const [statusMap, setStatusMap] = useState<Record<number, { ok: boolean; message: string }>>({});

    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (!form.data.label.trim() || !form.data.api_key.trim() || form.processing) return;
        form.post('/settings/connections', {
            preserveScroll: true,
            onSuccess: () => form.reset(),
            onFinish: () => form.setData('api_key', ''),
        });
    };

    const discover = async (connId: number) => {
        if (discoveringId !== null) return;
        setDiscoveringId(connId);
        try {
            const res = await fetch(`/settings/connections/${connId}/models`, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': readCsrfToken() },
            });
            const body = await res.json().catch(() => ({}));
            if (!res.ok) {
                setStatusMap((prev) => ({ ...prev, [connId]: { ok: false, message: body.message ?? 'تعذّر جلب النماذج.' } }));
                return;
            }
            setStatusMap((prev) => ({ ...prev, [connId]: { ok: body.source === 'live', message: body.message ?? 'تم تحديث النماذج.' } }));
            router.reload({ only: ['providerConnections', 'agentRoutes'] });
        } catch {
            setStatusMap((prev) => ({ ...prev, [connId]: { ok: false, message: 'تعذّر الاتصال بالخادم.' } }));
        } finally {
            setDiscoveringId(null);
        }
    };

    return (
        <section className="settings-fieldset multi-brand-section" aria-label="خزنة مفاتيح المزوّدين">
            <legend><KeyRound size={15} aria-hidden="true" /> خزنة الاتصالات والمفاتيح المشفّرة</legend>
            <p className="settings-description">أضف مفتاحًا واحدًا لمُوجّه مثل <strong>Token Router</strong> أو <strong>OpenRouter</strong> لتوزيع عشرات المودلات على الأقسام، أو أضف مفتاحًا مستقلًا لكل مزوّد.</p>

            {connections.length > 0 && (
                <ul className="vault-list">
                    {connections.map((conn) => {
                        const st = statusMap[conn.id];
                        return (
                            <li key={conn.id} className="vault-card">
                                <div className="draft-top">
                                    <div className="multi-brand-row">
                                        <strong>{conn.label}</strong>
                                        <small><bdi>{conn.provider_type}</bdi> · {conn.models.length} مودل متاح</small>
                                        {conn.base_url && <small dir="ltr">{conn.base_url}</small>}
                                    </div>
                                    <div className="vault-actions">
                                        <button type="button" className="button outline small" disabled={discoveringId === conn.id} onClick={() => discover(conn.id)}>
                                            {discoveringId === conn.id ? <LoaderCircle size={13} className="spinner" /> : <Sparkles size={13} />}
                                            جلب النماذج
                                        </button>
                                        <button type="button" className="icon-button" aria-label={`حذف ${conn.label}`} disabled={remove.processing}
                                            onClick={() => remove.delete(`/settings/connections/${conn.id}`, { preserveScroll: true })}>
                                            <Trash2 size={15} />
                                        </button>
                                    </div>
                                </div>
                                {st && <small className={st.ok ? 'model-discovery-note is-live' : 'form-error'}>{st.message}</small>}
                            </li>
                        );
                    })}
                </ul>
            )}

            <form className="settings-form compact-form" onSubmit={submit} autoComplete="off">
                <div className="settings-fields">
                    <div className="settings-field">
                        <label htmlFor="conn-label">اسم الاتصال</label>
                        <input id="conn-label" required maxLength={120} placeholder="مثال: Token Router الرئيسي"
                            value={form.data.label} onChange={(e) => form.setData('label', e.target.value)} />
                    </div>
                    <div className="settings-field">
                        <label htmlFor="conn-type">نوع المزوّد</label>
                        <select id="conn-type" value={form.data.provider_type} onChange={(e) => form.setData('provider_type', e.target.value)}>
                            {PROVIDER_TYPES.map((p) => <option key={p.id} value={p.id}>{p.label}</option>)}
                        </select>
                    </div>
                </div>
                {form.data.provider_type === 'openai_compatible' && (
                    <div className="settings-field">
                        <label htmlFor="conn-base-url">رابط HTTPS الأساسي (Base URL)</label>
                        <input id="conn-base-url" type="url" dir="ltr" required maxLength={255} placeholder="https://api.tokenrouter.com/v1"
                            value={form.data.base_url} onChange={(e) => form.setData('base_url', e.target.value)} />
                        {(form.errors as Record<string, string | undefined>).base_url && (
                            <p className="form-error" role="alert">{(form.errors as Record<string, string | undefined>).base_url}</p>
                        )}
                    </div>
                )}
                <div className="settings-fields">
                    <div className="settings-field">
                        <label htmlFor="conn-api-key">مفتاح API (للكتابة فقط)</label>
                        <input id="conn-api-key" type="password" autoComplete="new-password" dir="ltr" required maxLength={512}
                            placeholder="tr-... أو sk-..." value={form.data.api_key} onChange={(e) => form.setData('api_key', e.target.value)} />
                    </div>
                    <div className="settings-field">
                        <label htmlFor="conn-default-model">مودل افتراضي (اختياري)</label>
                        <input id="conn-default-model" dir="ltr" maxLength={100} placeholder="openai/gpt-4o-mini"
                            value={form.data.default_model} onChange={(e) => form.setData('default_model', e.target.value)} />
                    </div>
                </div>
                {(form.errors as Record<string, string | undefined>).api_key && (
                    <p className="form-error" role="alert">{(form.errors as Record<string, string | undefined>).api_key}</p>
                )}
                <button type="submit" className="button primary small" disabled={form.processing}>
                    <Plus size={14} /> حفظ الاتصال في الخزنة
                </button>
            </form>
        </section>
    );
}
