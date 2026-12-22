import { useForm } from '@inertiajs/react';
import { Palette } from 'lucide-react';
import type { FormEvent } from 'react';
import type { Draft } from '../types/agency';

interface PosterDesignFormProps {
    draft: Draft;
    onClose: () => void;
}

export function PosterDesignForm({ draft, onClose }: PosterDesignFormProps) {
    const form = useForm({
        dimensions: draft.poster_dimensions ?? '1080x1080',
        design_type: draft.poster_design_type ?? 'social_poster',
        language: draft.poster_language ?? 'ar',
        design_notes: '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(`/drafts/${draft.id}/design-poster`, {
            preserveScroll: true,
            onSuccess: () => onClose(),
        });
    };

    return (
        <form className="draft-editor" onSubmit={submit} aria-label="استوديو تصميم البوستر">
            <div className="draft-top">
                <strong className="draft-title"><Palette size={15} /> استوديو التصميم الجرافيكي</strong>
            </div>
            <div className="editor-grid">
                <div className="settings-field">
                    <label htmlFor={`poster-dim-${draft.id}`}>مقاس التصميم</label>
                    <select id={`poster-dim-${draft.id}`} value={form.data.dimensions} onChange={(e) => form.setData('dimensions', e.target.value)}>
                        <option value="1080x1080">مربع 1080×1080 (LinkedIn / Instagram)</option>
                        <option value="1080x1350">عمودي 1080×1350 (كاروسيل / Feed)</option>
                        <option value="1200x627">أفقي 1200×627 (LinkedIn / Facebook)</option>
                        <option value="1080x1920">ستوري 1080×1920 (Story / Reels)</option>
                    </select>
                </div>
                <div className="settings-field">
                    <label htmlFor={`poster-type-${draft.id}`}>نوع التصميم</label>
                    <select id={`poster-type-${draft.id}`} value={form.data.design_type} onChange={(e) => form.setData('design_type', e.target.value)}>
                        <option value="social_poster">بوستر سوشيال ميديا</option>
                        <option value="carousel_cover">غلاف كاروسيل</option>
                        <option value="quote_card">بطاقة اقتباس</option>
                        <option value="infographic">إنفوجرافيك</option>
                        <option value="product_launch">إطلاق منتج</option>
                    </select>
                </div>
                <div className="settings-field">
                    <label htmlFor={`poster-lang-${draft.id}`}>لغة التصميم</label>
                    <select id={`poster-lang-${draft.id}`} value={form.data.language} onChange={(e) => form.setData('language', e.target.value)}>
                        <option value="ar">العربية (RTL)</option>
                        <option value="en">English (LTR)</option>
                        <option value="bilingual">ثنائي اللغة</option>
                    </select>
                </div>
                <div className="settings-field">
                    <label htmlFor={`poster-notes-${draft.id}`}>ملاحظات إضافية للمصمم (اختياري)</label>
                    <textarea id={`poster-notes-${draft.id}`} rows={2} maxLength={400} placeholder="مثال: إبراز العنوان بخلفية داكنة هادئة..."
                        value={form.data.design_notes} onChange={(e) => form.setData('design_notes', e.target.value)} />
                </div>
            </div>
            <div className="draft-actions">
                <button type="submit" className="button primary small" disabled={form.processing}>
                    {form.processing ? 'جارٍ إنتاج البوستر...' : 'إنتاج البوستر'}
                </button>
                <button type="button" className="button outline small" onClick={onClose}>إلغاء</button>
            </div>
        </form>
    );
}
