import { ClipboardList, FileText } from 'lucide-react';
import type { Conversation } from '../types/agency';
import { DraftCard } from './DraftCard';
import { groupTasks, RunTaskGroup } from './RunTaskGroup';

export function WorkflowPanel({ conversation }: { conversation: Conversation | null }) {
    const tasks = conversation?.tasks ?? [];
    const drafts = conversation?.drafts ?? [];
    const completed = tasks.filter((task) => task.status === 'completed').length;
    const pendingDrafts = drafts.filter((draft) => draft.status === 'pending').length;
    return (
        <aside className="workflow-panel" id="workflow" aria-label="متابعة العمل والموافقات">
            <div className="workflow-header"><h2>متابعة العمل</h2><p>المهام والمحتوى لهذه المحادثة</p></div>
            <section className="workflow-section" aria-labelledby="task-heading">
                <div className="section-heading"><h3 id="task-heading"><ClipboardList size={18} /> مهام الوكلاء</h3><span className="section-count">{completed}/{tasks.length}</span></div>
                {tasks.length === 0 ? <p className="section-empty">ستظهر المهام هنا بعد إرسال طلب لصناعة المحتوى.</p> : groupTasks(tasks).map((group) => <RunTaskGroup key={group[0].run_id} tasks={group} />)}
            </section>
            <section className="workflow-section" aria-labelledby="draft-heading">
                <div className="section-heading"><h3 id="draft-heading"><FileText size={18} /> المسودات والموافقات</h3>{pendingDrafts > 0 && <span className="section-count">{pendingDrafts}</span>}</div>
                {drafts.length === 0 ? <p className="section-empty">لا توجد مسودات للمراجعة.</p> : drafts.map((draft) => <DraftCard key={draft.id} draft={draft} />)}
            </section>
        </aside>
    );
}
