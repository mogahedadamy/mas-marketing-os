import { AlertCircle, CheckCircle2, Clock3 } from 'lucide-react';
import type { AgencyTask } from '../types/agency';
import { ResultProvenance } from './ExecutionMode';

const statuses: Record<string, { label: string; tone: string }> = {
    queued: { label: 'في الانتظار', tone: 'warning' },
    running: { label: 'قيد التنفيذ', tone: 'progress' },
    processing: { label: 'قيد التنفيذ', tone: 'progress' },
    completed: { label: 'مكتمل', tone: 'success' },
    failed: { label: 'تعذر التنفيذ', tone: 'error' },
    blocked: { label: 'متوقف', tone: 'error' },
    cancelled: { label: 'ملغى', tone: 'muted' },
    unknown: { label: 'نتيجة غير مؤكدة', tone: 'warning' },
};

const departments: Record<string, string> = {
    Dialogue: 'مدير الوكالة · الحوار',
    CMO: 'مدير الوكالة · التخطيط',
    Writer: 'وكيل المحتوى · الكتابة',
    Reviewer: 'وكيل الجودة · المراجعة',
};

function TaskRow({ task }: { task: AgencyTask }) {
    const status = statuses[task.status] ?? { label: 'حالة غير معروفة', tone: 'muted' };
    const Icon = task.status === 'completed' ? CheckCircle2 : status.tone === 'error' ? AlertCircle : Clock3;
    return (
        <article className="task-row">
            <span className={`task-icon ${status.tone}`}><Icon size={18} aria-hidden="true" /></span>
            <div className="task-detail">
                <strong dir="auto">{departments[task.department] ?? task.department}</strong>
                <p dir="auto">{task.summary}</p>
                <div className="task-meta">
                    <span className={`state-pill ${status.tone}`}>{status.label}</span>
                    {task.skill_version && <span className="task-version" title={task.skill_key}>نسخة المهارة <bdi>{task.skill_version}</bdi></span>}
                </div>
                {task.result && (
                    <details className="task-result">
                        <summary>عرض النتيجة</summary>
                        <p dir="auto">{task.result}</p>
                    </details>
                )}
            </div>
        </article>
    );
}

export function groupTasks(tasks: AgencyTask[]): AgencyTask[][] {
    const groups = new Map<number, AgencyTask[]>();
    tasks.forEach((task) => {
        const group = groups.get(task.run_id);
        if (group) group.push(task);
        else groups.set(task.run_id, [task]);
    });
    return Array.from(groups.values());
}

export function RunTaskGroup({ tasks }: { tasks: AgencyTask[] }) {
    const run = tasks[0];
    if (!run) return null;
    const status = statuses[run.run_status];
    const stopped = ['failed', 'blocked', 'unknown'].includes(run.run_status);

    return (
        <div className="run-task-group" aria-label={`طلب ${run.run_id}`}>
            <div className="run-heading">
                <strong>طلب <bdi>#{run.run_id}</bdi></strong>
                {status && <span className={`state-pill ${status.tone}`}>{status.label}</span>}
            </div>
            <ResultProvenance result={run} />
            {tasks.map((task) => <TaskRow key={task.id} task={task} />)}
            {stopped && (
                <div className="run-error" role="alert">
                    {run.run_error && <p dir="auto">{run.run_error}</p>}
                    <p>{run.ai_mode === 'ai' ? 'راجع حالة التشغيل قبل إعادة إرسال الطلب.' : 'راجع حالة التشغيل واستعد المهمة المتوقفة.'}</p>
                </div>
            )}
        </div>
    );
}
