import { BarChart3 } from 'lucide-react';
import type { AnalyticsSummary } from '../types/publishing';

const SOURCE_LABELS: Record<string, string> = {
    linkedin_api: 'LinkedIn API رسمي',
    manual_entry: 'إدخال يدوي',
    test_fixture: 'بيانات اختبار معزولة',
};

function metricValue(value: number | null): string {
    return value === null ? 'غير متاح' : value.toLocaleString('ar');
}

export function AnalyticsPanel({ analytics }: { analytics?: AnalyticsSummary }) {
    const snapshots = analytics?.snapshots ?? [];

    return (
        <details className="workflow-details">
            <summary>
                <span><BarChart3 size={16} aria-hidden="true" /> أساس التحليلات</span>
                <span className="section-count">{snapshots.length}</span>
            </summary>
            {analytics?.permission && (
                <p className="history-meta">{analytics.permission.reason}</p>
            )}
            {snapshots.length === 0 ? (
                <p className="section-empty">
                    لا توجد مقاييس متاحة بعد. غياب الإذن أو البيانات لا يُحوّل إلى أصفار أو أرقام وهمية.
                </p>
            ) : (
                <div className="history-list">
                    {snapshots.map((snap) => (
                        <article className="history-card" key={snap.id}>
                            <div className="draft-top">
                                <strong><bdi>{snap.external_post_id}</bdi></strong>
                                <span className="state-pill muted">{SOURCE_LABELS[snap.source] ?? snap.source}</span>
                            </div>
                            <div className="analytics-grid">
                                <span>الظهور: <strong>{metricValue(snap.impressions)}</strong></span>
                                <span>الوصول: <strong>{metricValue(snap.members_reached)}</strong></span>
                                <span>التفاعل: <strong>{metricValue(snap.reactions)}</strong></span>
                                <span>التعليقات: <strong>{metricValue(snap.comments)}</strong></span>
                                <span>المشاركات: <strong>{metricValue(snap.reshares)}</strong></span>
                                <span>الحفظ: <strong>{metricValue(snap.saves)}</strong></span>
                            </div>
                            {snap.fetched_at && (
                                <p className="history-meta">آخر تحديث UTC: <bdi>{snap.fetched_at}</bdi></p>
                            )}
                        </article>
                    ))}
                </div>
            )}
        </details>
    );
}
