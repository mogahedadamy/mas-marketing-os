import { router } from '@inertiajs/react';
import { CalendarClock, ExternalLink, XCircle } from 'lucide-react';
import { useState } from 'react';
import type { PublicationRecord } from '../types/publishing';

const STATUS_LABELS: Record<string, { label: string; tone: string }> = {
    scheduled: { label: 'مجدول', tone: 'warning' },
    queued: { label: 'في الطابور', tone: 'progress' },
    executing: { label: 'جارٍ التنفيذ', tone: 'progress' },
    published: { label: 'منشور رسميًا', tone: 'success' },
    mock_published: { label: 'اكتملت المحاكاة', tone: 'success' },
    paused: { label: 'موقوف بالإيقاف العام', tone: 'warning' },
    missed: { label: 'فات الموعد', tone: 'warning' },
    uncertain: { label: 'نتيجة غير مؤكدة', tone: 'error' },
    failed: { label: 'فشل', tone: 'error' },
    blocked: { label: 'ممنوع/محجوب', tone: 'error' },
    cancelled: { label: 'ملغى', tone: 'muted' },
};

function formatInTimezone(iso: string | null, tz: string): string {
    if (!iso) return 'فوري';
    try {
        return new Intl.DateTimeFormat('ar', {
            dateStyle: 'medium',
            timeStyle: 'short',
            timeZone: tz || 'UTC',
        }).format(new Date(iso));
    } catch {
        return iso;
    }
}

export function PublishingHistory({
    publications,
    defaultTimezone,
}: {
    publications: PublicationRecord[];
    defaultTimezone: string;
}) {
    const [busyId, setBusyId] = useState<number | null>(null);
    const [rescheduleId, setRescheduleId] = useState<number | null>(null);
    const [nextTime, setNextTime] = useState('');

    const cancel = (id: number) => {
        setBusyId(id);
        router.post(`/publications/${id}/cancel`, {}, { preserveScroll: true, onFinish: () => setBusyId(null) });
    };

    const submitReschedule = (pub: PublicationRecord) => {
        if (!nextTime) return;
        setBusyId(pub.id);
        router.post(
            `/publications/${pub.id}/reschedule`,
            { scheduled_for: nextTime, schedule_timezone: pub.schedule_timezone || defaultTimezone || 'UTC' },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setRescheduleId(null);
                    setNextTime('');
                },
                onFinish: () => setBusyId(null),
            },
        );
    };

    return (
        <details className="workflow-details" open={publications.length > 0}>
            <summary>
                <span><CalendarClock size={16} aria-hidden="true" /> سجل النشر والجدولة</span>
                <span className="section-count">{publications.length}</span>
            </summary>
            {publications.length === 0 ? (
                <p className="section-empty">لا توجد عمليات نشر أو جدولة مسجلة بعد.</p>
            ) : (
                <div className="history-list">
                    {publications.map((pub) => {
                        const status = STATUS_LABELS[pub.status] ?? { label: pub.status, tone: 'muted' };
                        const canManage = ['scheduled', 'queued', 'paused', 'missed', 'failed'].includes(pub.status);
                        return (
                            <article className="history-card" key={pub.id}>
                                <div className="draft-top">
                                    <strong>
                                        عملية <bdi>#{pub.id}</bdi> · نسخة {pub.revision}
                                    </strong>
                                    <span className={`state-pill ${status.tone}`}>{status.label}</span>
                                </div>
                                <p className="history-meta">
                                    {pub.execution_mode === 'mock' ? 'محاكاة محلية' : 'LinkedIn API رسمي'} · {pub.destination_account_label}
                                </p>
                                <p className="history-meta">
                                    الموعد ({pub.schedule_timezone}): <bdi>{formatInTimezone(pub.scheduled_for, pub.schedule_timezone)}</bdi>
                                    {pub.scheduled_for && <> · UTC: <bdi>{pub.scheduled_for}</bdi></>}
                                </p>
                                {pub.external_post_id && (
                                    <p className="history-urn">
                                        معرّف المنشور: <bdi>{pub.external_post_id}</bdi>
                                        {pub.external_post_url && (
                                            <a href={pub.external_post_url} target="_blank" rel="noreferrer noopener" aria-label="رابط المنشور">
                                                <ExternalLink size={13} />
                                            </a>
                                        )}
                                    </p>
                                )}
                                {pub.error_message && <p className="history-error">{pub.error_message}</p>}
                                {canManage && (
                                    <div className="history-actions">
                                        <button
                                            type="button"
                                            className="button outline small"
                                            disabled={busyId === pub.id}
                                            onClick={() => cancel(pub.id)}
                                        >
                                            <XCircle size={14} /> إلغاء الجدولة
                                        </button>
                                        <button
                                            type="button"
                                            className="button outline small"
                                            disabled={busyId === pub.id}
                                            onClick={() => setRescheduleId(rescheduleId === pub.id ? null : pub.id)}
                                        >
                                            إعادة جدولة
                                        </button>
                                    </div>
                                )}
                                {rescheduleId === pub.id && (
                                    <div className="reschedule-box">
                                        <input
                                            type="datetime-local"
                                            aria-label="الموعد الجديد"
                                            value={nextTime}
                                            onChange={(e) => setNextTime(e.target.value)}
                                        />
                                        <button
                                            type="button"
                                            className="button primary small"
                                            disabled={busyId === pub.id || !nextTime}
                                            onClick={() => submitReschedule(pub)}
                                        >
                                            تأكيد (يتطلب موافقة جديدة)
                                        </button>
                                    </div>
                                )}
                            </article>
                        );
                    })}
                </div>
            )}
        </details>
    );
}
