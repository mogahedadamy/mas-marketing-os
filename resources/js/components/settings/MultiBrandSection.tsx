import { useForm } from '@inertiajs/react';
import { Briefcase, Plus, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import type { BrandItem } from '../../types/expansion';

export function MultiBrandSection({ brands = [] }: { brands?: BrandItem[] }) {
    const form = useForm({ name: '', tagline: '', profile: '', share_with_ai: false });
    const remove = useForm({});

    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (!form.data.name.trim() || form.processing) return;
        form.post('/brands', { preserveScroll: true, onSuccess: () => form.reset() });
    };

    return (
        <section className="settings-fieldset multi-brand-section" aria-label="العلامات الإضافية">
            <legend><Briefcase size={15} aria-hidden="true" /> علامات إضافية (تحت المالك الواحد)</legend>
            <p className="settings-description">أضف علاماتك الأخرى مثل Suda Technologies أو MAS Smart Solution أو حساباتي بذاكرة وموافقة مستقلة لكل علامة.</p>

            {brands.length > 0 && (
                <ul className="readiness-checks">
                    {brands.map((item) => (
                        <li key={item.id}>
                            <div className="multi-brand-row">
                                <strong>{item.name}</strong>
                                {item.tagline && <small>{item.tagline}</small>}
                                <small>الحسابات: {item.accounts_count} · مشاركة AI: {item.share_with_ai ? 'مفعّلة' : 'موقوفة'}</small>
                            </div>
                            <button
                                type="button"
                                className="icon-button"
                                aria-label={`حذف ${item.name}`}
                                disabled={remove.processing}
                                onClick={() => remove.delete(`/brands/${item.id}`, { preserveScroll: true })}
                            >
                                <Trash2 size={15} />
                            </button>
                        </li>
                    ))}
                </ul>
            )}

            <form className="settings-form compact-form" onSubmit={submit}>
                <div className="settings-fields">
                    <div className="settings-field">
                        <label htmlFor="new-brand-name">اسم العلامة</label>
                        <input id="new-brand-name" value={form.data.name} maxLength={120} required placeholder="مثال: حساباتي"
                            onChange={(e) => form.setData('name', e.target.value)} />
                    </div>
                    <div className="settings-field">
                        <label htmlFor="new-brand-tagline">وصف مختصر</label>
                        <input id="new-brand-tagline" value={form.data.tagline} maxLength={200} placeholder="تطبيق محاسبة للمتاجر"
                            onChange={(e) => form.setData('tagline', e.target.value)} />
                    </div>
                </div>
                <div className="settings-field">
                    <label htmlFor="new-brand-profile">سياق العلامة</label>
                    <textarea id="new-brand-profile" rows={2} maxLength={300} placeholder="الجمهور المستهدف ونبرة التواصل..."
                        value={form.data.profile} onChange={(e) => form.setData('profile', e.target.value)} />
                </div>
                <label className="settings-checkbox">
                    <input type="checkbox" checked={form.data.share_with_ai} onChange={(e) => form.setData('share_with_ai', e.target.checked)} />
                    <span><strong>السماح بمشاركة هذه العلامة مع مزوّد الذكاء الاصطناعي</strong></span>
                </label>
                {form.errors.name && <p className="form-error" role="alert">{form.errors.name}</p>}
                <button type="submit" className="button outline small" disabled={form.processing}>
                    <Plus size={14} /> إضافة علامة
                </button>
            </form>
        </section>
    );
}
