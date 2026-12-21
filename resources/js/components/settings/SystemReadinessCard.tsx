import { Activity, CheckCircle2, AlertTriangle } from 'lucide-react';
import type { SystemReadinessReport } from '../../types/publishing';

export function SystemReadinessCard({ readiness }: { readiness?: SystemReadinessReport }) {
    if (!readiness) return null;

    return (
        <section className="settings-fieldset" aria-label="جاهزية التشغيل والاستضافة">
            <legend><Activity size={15} aria-hidden="true" /> جاهزية التشغيل والاستضافة</legend>
            <div className={`readiness-mode ${readiness.scheduler_active ? 'active' : 'limited'}`}>
                {readiness.scheduler_active ? <CheckCircle2 size={16} /> : <AlertTriangle size={16} />}
                <span>{readiness.hosting_mode_label}</span>
            </div>
            <div className="readiness-stats">
                <span>قاعدة البيانات: <strong><bdi>{readiness.db_driver}</bdi></strong></span>
                <span>طابور المهام: <strong>{readiness.queued_jobs}</strong></span>
                <span>مجدول: <strong>{readiness.pending_schedules}</strong></span>
                <span>مهام فاشلة: <strong>{readiness.failed_jobs}</strong></span>
            </div>
            <ul className="readiness-checks">
                {readiness.checks.map((check) => (
                    <li key={check.key}>
                        <span>{check.label}</span>
                        <span className={`state-pill ${check.ok ? 'success' : 'error'}`}><bdi>{check.detail}</bdi></span>
                    </li>
                ))}
            </ul>
            {readiness.pilot_checklist && readiness.pilot_checklist.length > 0 && (
                <>
                    <strong className="settings-description" style={{ display: 'block', marginBottom: 6 }}>قائمة التشغيل الحي (Live Pilot):</strong>
                    <ul className="readiness-checks">
                        {readiness.pilot_checklist.map((item) => (
                            <li key={item.key}>
                                <div className="multi-brand-row">
                                    <span>{item.label}</span>
                                    <small>{item.detail}</small>
                                </div>
                                <span className={`state-pill ${item.ready ? 'success' : 'warning'}`}>{item.ready ? 'جاهز' : 'معلّق'}</span>
                            </li>
                        ))}
                    </ul>
                </>
            )}
            <p className="settings-description">
                أوامر الخادم: <bdi><code>php artisan mas:doctor</code></bdi> · <bdi><code>php artisan mas:pilot-check</code></bdi> · <bdi><code>php artisan mas:backup</code></bdi>
            </p>
        </section>
    );
}
