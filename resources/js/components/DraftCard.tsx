import { useForm } from '@inertiajs/react';
import { Check, ClipboardCheck, FileText, Send, X } from 'lucide-react';
import type { Draft } from '../types/agency';
import { ResultProvenance } from './ExecutionMode';

const draftStatuses: Record<string, { label: string; tone: string }> = {
    pending: { label: 'بانتظار الموافقة', tone: 'warning' },
    approved: { label: 'تمت الموافقة', tone: 'success' },
    rejected: { label: 'مرفوضة', tone: 'muted' },
    publishing: { label: 'جارٍ تنفيذ المحاكاة', tone: 'progress' },
    mock_published: { label: 'اكتملت المحاكاة', tone: 'success' },
    publish_failed: { label: 'تعذرت المحاكاة', tone: 'error' },
};

export function DraftCard({ draft }: { draft: Draft }) {
    const form = useForm({ revision: draft.revision });
    const actionErrors = form.errors as Record<string, string | undefined>;
    const status = draftStatuses[draft.status] ?? { label: draft.status, tone: 'muted' };
    const perform = (action: 'approve' | 'reject' | 'mock-publish') => {
        if (!form.processing) form.post(`/drafts/${draft.id}/${action}`, { preserveScroll: true });
    };

    return (
        <article className="draft-card" aria-label={draft.ai_mode === 'ai' ? 'مسودة منشور بالذكاء الاصطناعي' : 'مسودة منشور تجريبي'}>
            <div className="draft-top">
                <div className="draft-title"><FileText size={17} /><strong>مسودة منشور · نسخة {draft.revision}</strong></div>
                <span className={`state-pill ${status.tone}`}>{status.label}</span>
            </div>
            <ResultProvenance result={draft} />
            {draft.run_id && <p className="draft-run">الطلب <bdi>#{draft.run_id}</bdi></p>}
            <p className="draft-copy" dir="auto">{draft.content}</p>
            <div className="draft-target"><span className="platform-mark" aria-hidden="true">in</span><span>LinkedIn · نشر تجريبي فقط</span></div>
            {draft.status === 'pending' && (
                <div className="draft-actions">
                    <button type="button" className="button primary small" onClick={() => perform('approve')} disabled={form.processing}><Check size={16} /> موافقة</button>
                    <button type="button" className="button outline small" onClick={() => perform('reject')} disabled={form.processing}><X size={16} /> رفض</button>
                </div>
            )}
            {draft.status === 'approved' && (
                <button type="button" className="button primary mock-publish" disabled={form.processing} onClick={() => perform('mock-publish')}><Send size={16} /> تنفيذ نشر تجريبي</button>
            )}
            {actionErrors.draft && <p className="form-error" role="alert">{actionErrors.draft}</p>}
            {actionErrors.revision && <p className="form-error" role="alert">{actionErrors.revision}</p>}
            {draft.status === 'publish_failed' && <p className="form-error" role="alert">تعذرت محاكاة النشر. اطلب من مسؤول التشغيل استعادة المهمة. لم يحدث نشر خارجي.</p>}
            {draft.status === 'mock_published' && <p className="draft-complete"><ClipboardCheck size={16} /> تمت المحاكاة دون نشر خارجي.</p>}
        </article>
    );
}
