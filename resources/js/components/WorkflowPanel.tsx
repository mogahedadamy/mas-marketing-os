import { CheckCircle2, ClipboardList, Clock3, FileText, AlertCircle } from 'lucide-react';
import type { AgencyTask, Conversation } from '../types/agency';
import { DraftCard } from './DraftCard';

const taskStatuses: Record<string, { label: string; tone: string }> = {
    queued: { label: 'في الانتظار', tone: 'warning' },
    running: { label: 'قيد التنفيذ', tone: 'progress' },
    processing: { label: 'قيد التنفيذ', tone: 'progress' },
    completed: { label: 'مكتمل', tone: 'success' },
    failed: { label: 'تعذر التنفيذ', tone: 'error' },
};

const departmentLabels: Record<string, string> = { CMO: 'مدير الوكالة', Writer: 'فريق المحتوى', Reviewer: 'فريق المراجعة' };

function TaskRow({ task }: { task: AgencyTask }) {
    const status = taskStatuses[task.status] ?? { label: task.status, tone: 'muted' };
    const Icon = task.status === 'completed' ? CheckCircle2 : task.status === 'failed' ? AlertCircle : Clock3;
    return (
        <article className="task-row">
            <span className={`task-icon ${status.tone}`}><Icon size={18} /></span>
            <div className="task-detail"><strong dir="auto">{departmentLabels[task.department] ?? task.department}</strong><p dir="auto">{task.summary}</p><span className={`state-pill ${status.tone}`}>{status.label}</span></div>
        </article>
    );
}

export function WorkflowPanel({ conversation }: { conversation: Conversation | null }) {
    const tasks = conversation?.tasks ?? [];
    const drafts = conversation?.drafts ?? [];
    const completed = tasks.filter((task) => task.status === 'completed').length;
    const pendingDrafts = drafts.filter((draft) => draft.status === 'pending').length;
    return (
        <aside className="workflow-panel" id="workflow" aria-label="متابعة العمل والموافقات">
            <div className="workflow-header"><h2>متابعة العمل</h2><p>المهام والمحتوى لهذه المحادثة</p></div>
            <section className="workflow-section" aria-labelledby="task-heading">
                <div className="section-heading"><h3 id="task-heading"><ClipboardList size={18} /> مهام الفرق</h3><span className="section-count">{completed}/{tasks.length}</span></div>
                {tasks.length === 0 ? <p className="section-empty">ستظهر المهام هنا بعد إرسال أول طلب.</p> : tasks.map((task) => <TaskRow key={task.id} task={task} />)}
            </section>
            <section className="workflow-section" aria-labelledby="draft-heading">
                <div className="section-heading"><h3 id="draft-heading"><FileText size={18} /> المسودات والموافقات</h3>{pendingDrafts > 0 && <span className="section-count">{pendingDrafts}</span>}</div>
                {drafts.length === 0 ? <p className="section-empty">لا توجد مسودات للمراجعة.</p> : drafts.map((draft) => <DraftCard key={draft.id} draft={draft} />)}
            </section>
        </aside>
    );
}
