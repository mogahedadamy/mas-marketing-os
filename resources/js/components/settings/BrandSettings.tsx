import { useForm } from '@inertiajs/react';
import { LoaderCircle, Save, ShieldCheck } from 'lucide-react';
import type { FormEvent } from 'react';
import type { BrandProfile } from '../../types/settings';

type TextField = 'profile' | 'companies' | 'products' | 'positioning' | 'tone' | 'avoid' | 'approved_facts';
type BrandPayload = Omit<BrandProfile, 'updated_at'>;

const fields: { key: TextField; label: string; hint: string; max: number }[] = [
    { key: 'profile', label: 'الهوية المهنية', hint: 'دورك، خبرتك والمجالات التي تمثلك.', max: 300 },
    { key: 'companies', label: 'الشركات والعلامات', hint: 'أسماء الشركات والعلاقة بينها.', max: 300 },
    { key: 'products', label: 'المنتجات والخدمات', hint: 'المنتجات والمسؤولية عنها دون مبالغة.', max: 300 },
    { key: 'positioning', label: 'التموضع والجمهور', hint: 'الصورة المهنية التي تريد بناءها ومن تستهدف.', max: 300 },
    { key: 'tone', label: 'نبرة المحتوى', hint: 'مثل مهنية، بسيطة، عربية أو ثنائية اللغة.', max: 150 },
    { key: 'avoid', label: 'ما يجب تجنبه', hint: 'موضوعات أو ادعاءات أو أسلوب غير مناسب.', max: 150 },
    { key: 'approved_facts', label: 'حقائق معتمدة للنشر', hint: 'معلومات مؤكدة تسمح لوكلاء الوكالة بالاعتماد عليها.', max: 300 },
];

function payload(brand: BrandProfile): BrandPayload {
    return { profile: brand.profile, companies: brand.companies, products: brand.products, positioning: brand.positioning,
        tone: brand.tone, avoid: brand.avoid, approved_facts: brand.approved_facts, share_with_ai: brand.share_with_ai, revision: brand.revision };
}

export function BrandSettings({ brand }: { brand: BrandProfile }) {
    const form = useForm<BrandPayload>(payload(brand));
    function save(event: FormEvent) {
        event.preventDefault();
        if (form.processing) return;
        form.post('/settings/brand', {
            preserveScroll: true,
            onSuccess: (page) => {
                const saved = page.props.brand as BrandProfile | undefined;
                if (saved) {
                    form.setData(payload(saved));
                    form.setDefaults(payload(saved));
                }
            },
        });
    }

    return (
        <form className="settings-form" onSubmit={save}>
            <p className="settings-description">عرّف الوكالة بهويتك وشركاتك ومنتجاتك بكلماتك أنت. تُستخدم الذاكرة في الطلبات الجديدة؛ لا تتغير المسودات السابقة عند تعديلها.</p>
            <div className="settings-fields brand-fields">
                {fields.map((field) => (
                    <div key={field.key} className="settings-field">
                        <label htmlFor={`brand-${field.key}`}>{field.label}</label>
                        <textarea id={`brand-${field.key}`} dir="auto" maxLength={field.max}
                            rows={2} placeholder={field.hint} value={form.data[field.key]}
                            onChange={(event) => form.setData(field.key, event.target.value)}
                            disabled={form.processing} aria-invalid={!!form.errors[field.key]} />
                        {form.errors[field.key]
                            ? <p className="form-error" role="alert">{form.errors[field.key]}</p>
                            : <small className="field-limit">{form.data[field.key].length} / {field.max}</small>}
                    </div>
                ))}
            </div>
            <label className="settings-checkbox">
                <input type="checkbox" checked={form.data.share_with_ai} disabled={form.processing}
                    onChange={(event) => form.setData('share_with_ai', event.target.checked)} />
                <span><strong>السماح بإرسال ذاكرة العلامة إلى مزود الذكاء الاصطناعي</strong>
                    <small>اختياري. عند تفعيل الذكاء الاصطناعي فعليًا، قد تُرسل البيانات أعلاه مع طلب المحتوى. المحاكاة محلية. إيقاف المشاركة يمنع مشاركة الذاكرة في المراحل المعلّقة، ولا يسترجع البيانات التي أُرسلت مسبقًا.</small></span>
            </label>
            <p className="settings-inline-note"><ShieldCheck size={16} aria-hidden="true" /> لا تكتب كلمات مرور أو مفاتيح API أو بيانات خاصة هنا.</p>
            {form.errors.share_with_ai && <p className="form-error" role="alert">{form.errors.share_with_ai}</p>}
            {form.errors.revision && <p className="form-error" role="alert">{form.errors.revision}</p>}
            {form.recentlySuccessful && <p className="settings-success" role="status">تم حفظ ذاكرة العلامة.</p>}
            <div className="settings-save">
                <button type="submit" className="button primary" disabled={form.processing}>
                    {form.processing ? <LoaderCircle size={16} className="spinner" /> : <Save size={16} />} حفظ ذاكرة العلامة
                </button>
            </div>
        </form>
    );
}
