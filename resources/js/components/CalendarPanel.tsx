import { CalendarDays } from 'lucide-react';
import type { PublicationRecord } from '../types/publishing';

function dayBucket(iso: string | null, tz: string): string {
    if (!iso) return 'تنفيذ فوري';
    try {
        return new Intl.DateTimeFormat('ar', {
            weekday: 'short',
            month: 'short',
            day: 'numeric',
            timeZone: tz || 'UTC',
        }).format(new Date(iso));
    } catch {
        return iso.slice(0, 10);
    }
}

function timeOnly(iso: string | null, tz: string): string {
    if (!iso) return '—';
    try {
        return new Intl.DateTimeFormat('ar', {
            hour: '2-digit',
            minute: '2-digit',
            timeZone: tz || 'UTC',
        }).format(new Date(iso));
    } catch {
        return iso;
    }
}

export function CalendarPanel({
    publications,
    defaultTimezone,
}: {
    publications: PublicationRecord[];
    defaultTimezone: string;
}) {
    const items = publications.filter((p) => p.status !== 'cancelled');
    const grouped = items.reduce<Record<string, PublicationRecord[]>>((acc, item) => {
        const key = dayBucket(item.scheduled_for ?? item.completed_at ?? item.created_at, item.schedule_timezone || defaultTimezone);
        (acc[key] ??= []).push(item);
        return acc;
    }, {});

    const days = Object.entries(grouped);

    return (
        <details className="workflow-details">
            <summary>
                <span><CalendarDays size={16} aria-hidden="true" /> تقويم المحتوى</span>
                <span className="section-count">{items.length}</span>
            </summary>
            {days.length === 0 ? (
                <p className="section-empty">لا توجد منشورات مجدولة أو مكتملة في التقويم بعد.</p>
            ) : (
                <div className="calendar-days">
                    {days.map(([day, list]) => (
                        <div className="calendar-day" key={day}>
                            <strong className="calendar-day-title">{day}</strong>
                            <ul>
                                {list.map((pub) => (
                                    <li key={pub.id}>
                                        <span className="calendar-time"><bdi>{timeOnly(pub.scheduled_for ?? pub.completed_at, pub.schedule_timezone || defaultTimezone)}</bdi></span>
                                        <span>#{pub.id} · نسخة {pub.revision} · {pub.execution_mode === 'mock' ? 'محاكاة' : 'LinkedIn'}</span>
                                        <span className="state-pill muted">{pub.status}</span>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    ))}
                </div>
            )}
        </details>
    );
}
