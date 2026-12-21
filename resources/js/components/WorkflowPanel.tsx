import { ClipboardList, FileText } from 'lucide-react';
import type { Conversation } from '../types/agency';
import type { CommunityItem, DepartmentItem } from '../types/expansion';
import type { AnalyticsSummary, AuditLogEntry, PublicationRecord, SafetyStatus } from '../types/publishing';
import { AgencyWorkbenchPanel } from './AgencyWorkbenchPanel';
import { AnalyticsPanel } from './AnalyticsPanel';
import { AuditLogPanel } from './AuditLogPanel';
import { CalendarPanel } from './CalendarPanel';
import { DraftCard } from './DraftCard';
import { PublishingHistory } from './PublishingHistory';
import { groupTasks, RunTaskGroup } from './RunTaskGroup';

interface WorkflowPanelProps {
    conversation: Conversation | null;
    publications?: PublicationRecord[];
    analytics?: AnalyticsSummary;
    auditLogs?: AuditLogEntry[];
    departments?: DepartmentItem[];
    communityItems?: CommunityItem[];
    safety?: SafetyStatus;
    canExternalPublish?: boolean;
}

export function WorkflowPanel({
    conversation,
    publications = [],
    analytics,
    auditLogs = [],
    departments = [],
    communityItems = [],
    safety,
    canExternalPublish = false,
}: WorkflowPanelProps) {
    const tasks = conversation?.tasks ?? [];
    const drafts = conversation?.drafts ?? [];
    const completed = tasks.filter((task) => task.status === 'completed').length;
    const pendingDrafts = drafts.filter((draft) => draft.status === 'pending').length;
    const timezone = safety?.timezone ?? 'UTC';

    return (
        <aside className="workflow-panel" id="workflow" aria-label="متابعة العمل والموافقات">
            <div className="workflow-header"><h2>متابعة العمل</h2><p>المهام والمحتوى والجدولة لهذه المحادثة</p></div>
            <section className="workflow-section" aria-labelledby="task-heading">
                <div className="section-heading"><h3 id="task-heading"><ClipboardList size={18} /> مهام الوكلاء</h3><span className="section-count">{completed}/{tasks.length}</span></div>
                {tasks.length === 0 ? <p className="section-empty">ستظهر المهام هنا بعد إرسال طلب لصناعة المحتوى.</p> : groupTasks(tasks).map((group) => <RunTaskGroup key={group[0].run_id} tasks={group} />)}
            </section>
            <section className="workflow-section" aria-labelledby="draft-heading">
                <div className="section-heading"><h3 id="draft-heading"><FileText size={18} /> المسودات والموافقات</h3>{pendingDrafts > 0 && <span className="section-count">{pendingDrafts}</span>}</div>
                {drafts.length === 0 ? (
                    <p className="section-empty">لا توجد مسودات للمراجعة.</p>
                ) : (
                    drafts.map((draft) => (
                        <DraftCard
                            key={draft.id}
                            draft={draft}
                            defaultTimezone={timezone}
                            canExternalPublish={canExternalPublish}
                        />
                    ))
                )}
            </section>
            <CalendarPanel publications={publications} defaultTimezone={timezone} />
            <PublishingHistory publications={publications} defaultTimezone={timezone} />
            <AnalyticsPanel analytics={analytics} />
            <AuditLogPanel logs={auditLogs} />
            <AgencyWorkbenchPanel departments={departments} communityItems={communityItems} />
        </aside>
    );
}
