import { useForm } from '@inertiajs/react';
import { Check, Copy, Layers, MessageCircle, X } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import type { CommunityItem, DepartmentItem } from '../types/expansion';

const CLASS_LABELS: Record<string, { label: string; tone: string }> = {
    lead: { label: 'فرصة / عميل محتمل', tone: 'success' },
    technical_question: { label: 'سؤال تقني', tone: 'progress' },
    sensitive: { label: 'حساس · مراجعة بشرية', tone: 'error' },
    spam: { label: 'مزعج / ترويجي', tone: 'muted' },
    feedback: { label: 'تفاعل عام', tone: 'warning' },
};

const STATUS_LABELS: Record<string, string> = {
    pending: 'بانتظار الاعتماد',
    approved: 'معتمد للنسخ',
    copied: 'نُسخ يدويًا',
    dismissed: 'مُغلق',
};

export function AgencyWorkbenchPanel({
    departments = [],
    communityItems = [],
}: {
    departments?: DepartmentItem[];
    communityItems?: CommunityItem[];
}) {
    const form = useForm({ platform: 'linkedin', author_label: '', comment_text: '' });
    const action = useForm({});
    const [copiedId, setCopiedId] = useState<number | null>(null);

    const submitComment = (event: FormEvent) => {
        event.preventDefault();
        if (!form.data.comment_text.trim() || form.processing) return;
        form.post('/community/items', { preserveScroll: true, onSuccess: () => form.reset('author_label', 'comment_text') });
    };

    const copyReply = (item: CommunityItem) => {
        if (item.suggested_reply && navigator.clipboard?.writeText) {
            navigator.clipboard.writeText(item.suggested_reply).catch(() => {});
        }
        setCopiedId(item.id);
        action.post(`/community/items/${item.id}/copy`, { preserveScroll: true });
    };

    return (
        <>
            {departments.length > 0 && (
                <details className="workflow-details">
                    <summary>
                        <span><Layers size={15} aria-hidden="true" /> أقسام الوكالة ({departments.length})</span>
                        <span className="section-count">داخلية فقط</span>
                    </summary>
                    <ul className="audit-list">
                        {departments.map((dept) => (
                            <li key={dept.id} className="audit-item">
                                <div className="draft-top">
                                    <strong>{dept.name}</strong>
                                    <span className="state-pill muted"><bdi>{dept.role}</bdi></span>
                                </div>
                                <small>المهارات: <bdi>{dept.skills.join(' · ')}</bdi></small>
                            </li>
                        ))}
                    </ul>
                </details>
            )}

            <details className="workflow-details">
                <summary>
                    <span><MessageCircle size={15} aria-hidden="true" /> إدارة المجتمع والتعليقات</span>
                    <span className="section-count">{communityItems.length}</span>
                </summary>
                <form className="draft-editor" onSubmit={submitComment}>
                    <div className="settings-field">
                        <label htmlFor="community-platform">المنصة</label>
                        <select
                            id="community-platform"
                            value={form.data.platform}
                            onChange={(e) => form.setData('platform', e.target.value)}
                        >
                            <option value="linkedin">LinkedIn</option>
                            <option value="x">X (Twitter)</option>
                            <option value="instagram">Instagram</option>
                            <option value="facebook">Facebook Pages</option>
                        </select>
                    </div>
                    <div className="settings-field">
                        <label htmlFor="community-author">اسم المعلّق (اختياري)</label>
                        <input
                            id="community-author"
                            value={form.data.author_label}
                            maxLength={120}
                            placeholder="مثال: مؤسس متجر"
                            onChange={(e) => form.setData('author_label', e.target.value)}
                        />
                    </div>
                    <div className="settings-field">
                        <label htmlFor="community-comment">نص التعليق (إدخال يدوي)</label>
                        <textarea
                            id="community-comment"
                            rows={2}
                            maxLength={2000}
                            required
                            placeholder="الصق التعليق لتصنيفه واقتراح رد متوازن..."
                            value={form.data.comment_text}
                            onChange={(e) => form.setData('comment_text', e.target.value)}
                        />
                    </div>
                    <button type="submit" className="button primary small" disabled={form.processing}>تصنيف واقتراح رد</button>
                </form>

                {communityItems.length > 0 && (
                    <ul className="history-list">
                        {communityItems.map((item) => {
                            const badge = CLASS_LABELS[item.classification] ?? { label: item.classification, tone: 'muted' };
                            return (
                                <li key={item.id} className="history-card">
                                    <div className="draft-top">
                                        <strong>{item.author_label} · <bdi>{item.platform}</bdi></strong>
                                        <span className={`state-pill ${badge.tone}`}>{badge.label}</span>
                                    </div>
                                    <p dir="auto">{item.comment_text}</p>
                                    {item.suggested_reply && (
                                        <p className="history-meta" dir="auto"><strong>الرد المقترح:</strong> {item.suggested_reply}</p>
                                    )}
                                    <small className="history-meta">الحالة: {STATUS_LABELS[item.status] ?? item.status}</small>
                                    {item.status !== 'dismissed' && (
                                        <div className="history-actions">
                                            {item.status === 'pending' && (
                                                <button type="button" className="button primary small" disabled={action.processing} onClick={() => action.post(`/community/items/${item.id}/approve`, { preserveScroll: true })}>
                                                    <Check size={13} /> اعتماد
                                                </button>
                                            )}
                                            {(item.status === 'approved' || item.status === 'copied') && (
                                                <button type="button" className="button outline small" disabled={action.processing} onClick={() => copyReply(item)}>
                                                    <Copy size={13} /> {copiedId === item.id || item.status === 'copied' ? 'تم النسخ' : 'نسخ الرد'}
                                                </button>
                                            )}
                                            <button type="button" className="button outline small" disabled={action.processing} onClick={() => action.post(`/community/items/${item.id}/dismiss`, { preserveScroll: true })}>
                                                <X size={13} /> تجاهل
                                            </button>
                                        </div>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                )}
            </details>
        </>
    );
}
