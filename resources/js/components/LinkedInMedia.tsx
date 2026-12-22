import { useForm, usePage } from '@inertiajs/react';
import type { Draft } from '../types/agency';

type Item = NonNullable<Draft['attachments']>[number];

export function MediaPreview({ items }: { items: Item[] }) {
    return items.length ? <ol style={{ paddingInlineStart: 22 }}>
        {items.map(({ id, mime }, i) => {
            const src = '/linkedin/media/' + id;
            return <li key={id}>
                {items.length > 1 && i === 0 && <strong>الغلاف · </strong>}
                {mime.startsWith('image/') ? <img src={src} alt={'صورة ' + (i + 1)} style={{ maxWidth: '100%', maxHeight: 240 }} /> :
                    mime === 'video/mp4' ? <video src={src} controls preload="metadata" style={{ maxWidth: '100%' }} /> :
                        <a href={src} download>تنزيل PDF للمراجعة</a>}
            </li>;
        })}
    </ol> : null;
}

export function LinkedInMedia({ ids, select, existing }: {
    ids: number[]; select: (ids: number[]) => void; existing: Item[];
}) {
    const { mediaLibrary = [] } = usePage<{ mediaLibrary?: Item[] }>().props;
    const library = Array.from(new Map([...mediaLibrary, ...existing].map(item => [item.id, item])).values());
    const upload = useForm<{ file: File | null }>({ file: null });
    return <div className="settings-field">
        <strong>مكتبة الوسائط الخاصة</strong>
        <small>صورة JPEG أو PNG حتى ٥ ميغابايت، أو PDF أو فيديو MP4 حتى ٢٠ ميغابايت. اختر حتى ١٠ صور JPEG بالترتيب لإنشاء مستند واحد. الصورة الأولى هي الغلاف.</small>
        <input type="file" aria-label="ملف جديد" accept="image/jpeg,image/png,video/mp4,application/pdf"
            onChange={e => upload.setData('file', e.target.files?.[0] ?? null)} />
        <button type="button" className="button outline small" disabled={!upload.data.file || upload.processing}
            onClick={() => upload.post('/linkedin/media', { preserveScroll: true, onSuccess: () => upload.reset() })}>
            {upload.processing ? 'جارٍ الحفظ…' : 'حفظ في المكتبة'}
        </button>
        {upload.errors.file && <p role="alert">{upload.errors.file}</p>}
        <select aria-label="اختيار من المكتبة" value="" disabled={ids.length >= 10}
            onChange={e => select([...ids, Number(e.target.value)])}>
            <option value="" disabled>اختر من المكتبة لإرفاق الملف</option>
            {library.filter(item => !ids.includes(item.id)).map(item =>
                <option key={item.id} value={item.id}>{item.mime} · #{item.id}</option>)}
        </select>
        {ids.map((id, index) => <button type="button" className="button small" key={id}
            onClick={() => select(ids.filter(value => value !== id))}>إزالة الملف #{id} · الترتيب {index + 1}</button>)}
        <MediaPreview items={ids.flatMap(id => library.filter(item => item.id === id))} />
    </div>;
}
