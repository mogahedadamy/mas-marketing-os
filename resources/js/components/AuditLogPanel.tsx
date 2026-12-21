import { ScrollText } from 'lucide-react';
import type { AuditLogEntry } from '../types/publishing';

export function AuditLogPanel({ logs }: { logs: AuditLogEntry[] }) {
    return (
        <details className="workflow-details">
            <summary>
                <span><ScrollText size={16} aria-hidden="true" /> سجل التدقيق</span>
                <span className="section-count">{logs.length}</span>
            </summary>
            {logs.length === 0 ? (
                <p className="section-empty">لا توجد أحداث تدقيق مسجلة بعد.</p>
            ) : (
                <ul className="audit-list">
                    {logs.map((entry) => (
                        <li key={entry.id} className="audit-item">
                            <div className="draft-top">
                                <span className="audit-event"><bdi>{entry.event}</bdi></span>
                                <span className="state-pill muted">{entry.outcome}</span>
                            </div>
                            <p>{entry.summary}</p>
                            {entry.created_at && <small><bdi>{entry.created_at}</bdi></small>}
                        </li>
                    ))}
                </ul>
            )}
        </details>
    );
}
