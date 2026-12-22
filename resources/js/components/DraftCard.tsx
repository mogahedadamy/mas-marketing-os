import { MediaPreview } from './LinkedInMedia';
import { useForm } from '@inertiajs/react';
import { CalendarClock, Check, ClipboardCheck, Copy, Download, Edit3, FileText, Palette, Send, Sparkles, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { Draft } from '../types/agency';
import { DraftEditorForm } from './DraftEditorForm';
import { ResultProvenance } from './ExecutionMode';
import { PosterDesignForm } from './PosterDesignForm';

const draftStatuses: Record<string, { label: string; tone: string }> = {
    pending: { label: 'بانتظار الموافقة', tone: 'warning' },
    approved: { label: 'تمت الموافقة', tone: 'success' },
    scheduled: { label: 'مجدولة للتنفيذ', tone: 'warning' },
    rejected: { label: 'مرفوضة', tone: 'muted' },
    publishing: { label: 'جارٍ التنفيذ', tone: 'progress' },
    mock_published: { label: 'اكتملت المحاكاة', tone: 'success' },
    published: { label: 'منشورة رسميًا', tone: 'success' },
    publish_failed: { label: 'تعذر التنفيذ', tone: 'error' },
};

const modeLabels: Record<string, string> = {
    mock: 'محاكاة محلية فقط',
    linkedin_api: 'LinkedIn API رسمي',
    manual: 'نسخ ونشر يدوي',
};

const platformMarks: Record<string, string> = {
    linkedin: 'in',
    x: 'X',
    instagram: 'IG',
    facebook: 'fb',
};

export function DraftCard({
    draft,
    defaultTimezone = 'UTC',
    canExternalPublish = false,
}: {
    draft: Draft;
    defaultTimezone?: string;
    canExternalPublish?: boolean;
}) {
    const [editing, setEditing] = useState(false);
    const [designing, setDesigning] = useState(false);
    const [copied, setCopied] = useState(false);
    const form = useForm({ revision: draft.revision });
    const briefForm = useForm({ format: 'carousel' });

    useEffect(() => {
        form.setData('revision', draft.revision);
    }, [draft.revision]);

    const actionErrors = form.errors as Record<string, string | undefined>;
    const status = draftStatuses[draft.status] ?? { label: draft.status, tone: 'muted' };
    const mode = draft.execution_mode ?? 'mock';
    const platform = draft.destination_platform ?? 'linkedin';
    const targetLabel = draft.destination_account_label ?? 'LinkedIn · نشر تجريبي فقط';
    const perform = (action: 'approve' | 'reject' | 'mock-publish' | 'schedule' | 'manual-copy') => {
        if (!form.processing) form.post(`/drafts/${draft.id}/${action}`, { preserveScroll: true });
    };

    const copyManually = () => {
        const parts = [draft.caption || draft.content];
        if (draft.hashtags && draft.hashtags.length > 0) parts.push(draft.hashtags.join(' '));
        if (navigator.clipboard?.writeText) {
            navigator.clipboard.writeText(parts.join('\n\n')).catch(() => {});
        }
        setCopied(true);
        perform('manual-copy');
    };

    const showScheduleAction = draft.status === 'approved' && (Boolean(draft.scheduled_for) || mode === 'linkedin_api');
    const showLegacyMockAction = draft.status === 'approved' && !draft.scheduled_for && mode === 'mock';
    const hasFinalPreview = Boolean(draft.poster_url || (draft.hashtags && draft.hashtags.length > 0));

    return (
        <article className="draft-card" aria-label={draft.ai_mode === 'ai' ? 'مسودة منشور بالذكاء الاصطناعي' : 'مسودة منشور تجريبي'}>
            <div className="draft-top">
                <div className="draft-title"><FileText size={17} /><strong>مسودة منشور · نسخة {draft.revision}</strong></div>
                <span className={`state-pill ${status.tone}`}>{status.label}</span>
            </div>
            <ResultProvenance result={draft} />
            {draft.run_id && <p className="draft-run">الطلب <bdi>#{draft.run_id}</bdi></p>}
            {platform === 'linkedin' && <strong>معاينة LinkedIn · {draft.scheduled_for ? 'مجدول' : 'دون موعد محدد'}</strong>}
            <p className="draft-copy" style={{ overflowWrap: 'anywhere', whiteSpace: 'pre-wrap' }} dir="auto">{draft.content}</p>
            <MediaPreview items={draft.attachments ?? []} />
            {platform === 'linkedin' && draft.content.match(/https?:\/\/[^\s]+/gi)?.map((url, index) =>
                <small key={index} style={{ overflowWrap: 'anywhere' }}>رابط · <bdi>{url}</bdi></small>)}

            {hasFinalPreview && (
                <div className="final-post-preview" aria-label="معاينة المنشور النهائي">
                    {draft.poster_url && (
                        <div className="poster-preview-wrap">
                            <img src={draft.poster_url} alt={draft.creative_brief?.alt_text ?? 'تصميم البوستر'} className="poster-preview-img" loading="lazy" />
                            <div className="poster-meta-bar">
                                <span className="state-pill muted">
                                    <bdi>{draft.poster_dimensions ?? '1080x1080'}</bdi> · {draft.poster_source === 'ai_image' ? 'AI Image' : 'استوديو محلي SVG'}
                                </span>
                                <a href={draft.poster_url} download className="poster-download-link"><Download size={13} /> تحميل</a>
                            </div>
                        </div>
                    )}
                    {draft.hashtags && draft.hashtags.length > 0 && (
                        <div className="hashtag-list" aria-label="الهاشتاغات التسويقية">
                            {draft.hashtags.map((tag) => (
                                <span key={tag} className="hashtag-chip">{tag}</span>
                            ))}
                        </div>
                    )}
                </div>
            )}

            <div className="draft-target">
                <span className="platform-mark" aria-hidden="true">{platformMarks[platform] ?? 'in'}</span>
                <span>{targetLabel} · {modeLabels[mode] ?? mode}</span>
            </div>
            <div className="draft-meta-list">
                {draft.scheduled_for && (
                    <span>الموعد المحدد ({draft.schedule_timezone ?? defaultTimezone}): <bdi>{draft.scheduled_for}</bdi> (UTC)</span>
                )}
                {draft.approval_hash_prefix && (
                    <span>بصمة الموافقة: <bdi>{draft.approval_hash_prefix}</bdi></span>
                )}
            </div>

            {draft.creative_brief && (
                <div className="creative-brief-box">
                    <div className="draft-top">
                        <strong>موجز بصري ({draft.creative_brief.format})</strong>
                        <span className="state-pill success">محلي</span>
                    </div>
                    <p>{draft.creative_brief.headline}</p>
                    <small>{draft.creative_brief.visual_direction}</small>
                    {draft.creative_brief.slides && draft.creative_brief.slides.length > 0 && (
                        <ol className="brief-slides">
                            {draft.creative_brief.slides.map((s) => (
                                <li key={s.index}><strong>{s.title}:</strong> {s.body}</li>
                            ))}
                        </ol>
                    )}
                </div>
            )}

            {editing ? (
                <DraftEditorForm draft={draft} defaultTimezone={defaultTimezone} canExternalPublish={canExternalPublish} onClose={() => setEditing(false)} />
            ) : designing ? (
                <PosterDesignForm draft={draft} onClose={() => setDesigning(false)} />
            ) : (
                <>
                    {draft.status === 'pending' && (
                        <div className="draft-actions">
                            <button type="button" className="button primary small" onClick={() => perform('approve')} disabled={form.processing}><Check size={16} /> موافقة</button>
                            <button type="button" className="button outline small" onClick={() => perform('reject')} disabled={form.processing}><X size={16} /> رفض</button>
                        </div>
                    )}
                    {showLegacyMockAction && (
                        <button type="button" className="button primary mock-publish" disabled={form.processing} onClick={() => perform('mock-publish')}><Send size={16} /> تنفيذ نشر تجريبي</button>
                    )}
                    {showScheduleAction && (
                        <button type="button" className="button primary mock-publish" disabled={form.processing} onClick={() => perform('schedule')}>
                            <CalendarClock size={16} /> {draft.scheduled_for ? 'تأكيد الجدولة للنسخة المعتمدة' : 'إدراج للتنفيذ الرسمي'}
                        </button>
                    )}
                    <div className="draft-secondary-actions">
                        {draft.status !== 'publishing' && draft.status !== 'published' && (
                            <button type="button" className="button outline small" onClick={() => setEditing(true)} disabled={form.processing}>
                                <Edit3 size={14} /> تعديل / جدولة
                            </button>
                        )}
                        <button type="button" className="button outline small" onClick={() => setDesigning(true)} disabled={form.processing}>
                            <Palette size={14} /> تصميم بوستر
                        </button>
                        <button type="button" className="button outline small" onClick={copyManually} disabled={form.processing}>
                            <Copy size={14} /> {copied ? 'تم النسخ (يدوي)' : 'نسخ للنشر اليدوي'}
                        </button>
                        <button type="button" className="button outline small" disabled={briefForm.processing}
                            onClick={() => briefForm.post(`/drafts/${draft.id}/creative-brief`, { preserveScroll: true })}>
                            <Sparkles size={14} /> موجز بصري
                        </button>
                    </div>
                </>
            )}

            {actionErrors.draft && <p className="form-error" role="alert">{actionErrors.draft}</p>}
            {actionErrors.revision && <p className="form-error" role="alert">{actionErrors.revision}</p>}
            {actionErrors.scheduled_for && <p className="form-error" role="alert">{actionErrors.scheduled_for}</p>}
            {draft.status === 'publish_failed' && <p className="form-error" role="alert">تعذر التنفيذ أو أُوقف. راجع سجل النشر أو استخدم النسخ اليدوي.</p>}
            {draft.status === 'mock_published' && <p className="draft-complete"><ClipboardCheck size={16} /> تمت المحاكاة دون نشر خارجي.</p>}
            {draft.status === 'published' && <p className="draft-complete"><ClipboardCheck size={16} /> تم النشر عبر LinkedIn الرسمي (راجع معرّف المنشور في السجل).</p>}
        </article>
    );
}
