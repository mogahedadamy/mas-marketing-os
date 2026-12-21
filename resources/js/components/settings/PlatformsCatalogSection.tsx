import { useForm } from '@inertiajs/react';
import { Globe, Plus, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import type { BrandItem, PlatformAccountItem, PlatformOverview } from '../../types/expansion';

export function PlatformsCatalogSection({
    platforms = [],
    accounts = [],
    brands = [],
}: {
    platforms?: PlatformOverview[];
    accounts?: PlatformAccountItem[];
    brands?: BrandItem[];
}) {
    const form = useForm({ platform: 'x', brand_id: '', label: '', handle: '' });
    const remove = useForm({});

    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (!form.data.label.trim() || form.processing) return;
        form.post('/platforms/accounts', { preserveScroll: true, onSuccess: () => form.reset('label', 'handle') });
    };

    if (platforms.length === 0) return null;

    return (
        <section className="settings-fieldset multi-brand-section" aria-label="سجل المنصات والحسابات الاجتماعية">
            <legend><Globe size={15} aria-hidden="true" /> المنصات الرسمية والحسابات المسجّلة</legend>
            <div className="capability-list">
                {platforms.map((platform) => (
                    <div className="capability-row" key={platform.id}>
                        <div className="draft-top">
                            <strong>{platform.label}</strong>
                            <span className="state-pill muted">حد {platform.max_characters} حرف</span>
                        </div>
                        <p>{platform.compliance_note}</p>
                        <small className="capability-scopes"><bdi>{platform.official_api_summary}</bdi></small>
                    </div>
                ))}
            </div>

            {accounts.length > 0 && (
                <ul className="readiness-checks" style={{ marginTop: 10 }}>
                    {accounts.map((acc) => (
                        <li key={acc.id}>
                            <div className="multi-brand-row">
                                <strong>{acc.label}</strong>
                                <small><bdi>{acc.platform}</bdi>{acc.handle ? ` · @${acc.handle}` : ''}{acc.brand_name ? ` · ${acc.brand_name}` : ''}</small>
                            </div>
                            <button type="button" className="icon-button" aria-label={`حذف ${acc.label}`} disabled={remove.processing}
                                onClick={() => remove.delete(`/platforms/accounts/${acc.id}`, { preserveScroll: true })}>
                                <Trash2 size={15} />
                            </button>
                        </li>
                    ))}
                </ul>
            )}

            <form className="settings-form compact-form" onSubmit={submit} style={{ marginTop: 10 }}>
                <div className="settings-fields">
                    <div className="settings-field">
                        <label htmlFor="acc-platform">المنصة</label>
                        <select id="acc-platform" value={form.data.platform} onChange={(e) => form.setData('platform', e.target.value)}>
                            {platforms.map((p) => <option key={p.id} value={p.id}>{p.label}</option>)}
                        </select>
                    </div>
                    <div className="settings-field">
                        <label htmlFor="acc-brand">العلامة المرتبطة (اختياري)</label>
                        <select id="acc-brand" value={form.data.brand_id} onChange={(e) => form.setData('brand_id', e.target.value)}>
                            <option value="">العلامة الرئيسية</option>
                            {brands.map((b) => <option key={b.id} value={String(b.id)}>{b.name}</option>)}
                        </select>
                    </div>
                    <div className="settings-field">
                        <label htmlFor="acc-label">اسم الحساب</label>
                        <input id="acc-label" value={form.data.label} maxLength={120} required placeholder="مثال: حساباتي على X"
                            onChange={(e) => form.setData('label', e.target.value)} />
                    </div>
                    <div className="settings-field">
                        <label htmlFor="acc-handle">المعرّف / Handle</label>
                        <input id="acc-handle" dir="ltr" value={form.data.handle} maxLength={120} placeholder="@hesabaty"
                            onChange={(e) => form.setData('handle', e.target.value)} />
                    </div>
                </div>
                <button type="submit" className="button outline small" disabled={form.processing}>
                    <Plus size={14} /> تسجيل حساب
                </button>
            </form>
        </section>
    );
}
