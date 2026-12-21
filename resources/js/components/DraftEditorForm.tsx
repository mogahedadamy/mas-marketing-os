import { useForm } from '@inertiajs/react';
import type { Draft } from '../types/agency';

interface DraftEditorFormProps {
    draft: Draft;
    defaultTimezone: string;
    canExternalPublish: boolean;
    onClose: () => void;
}

export function DraftEditorForm({ draft, defaultTimezone, canExternalPublish, onClose }: DraftEditorFormProps) {
    const form = useForm({
        revision: draft.revision,
        content: draft.content,
        execution_mode: draft.execution_mode ?? 'mock',
        destination_account_key: draft.destination_account_key ?? 'mock:linkedin',
        scheduled_for: '',
        schedule_timezone: draft.schedule_timezone ?? defaultTimezone ?? 'UTC',
        change_note: '',
    });

    const errors = form.errors as Record<string, string | undefined>;

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post(`/drafts/${draft.id}/edit`, {
            preserveScroll: true,
            onSuccess: () => onClose(),
        });
    };

    return (
        <form className="draft-editor" onSubmit={submit} aria-label="تعديل النسخة والجدولة">
            <p className="editor-warning">حفظ أي تعديل ينشئ نسخة جديدة ويلغي الموافقة السابقة وأي جدولة معلقة.</p>
            <div className="settings-field">
                <label htmlFor={`draft-content-${draft.id}`}>نص المنشور</label>
                <textarea
                    id={`draft-content-${draft.id}`}
                    rows={4}
                    maxLength={3000}
                    value={form.data.content}
                    onChange={(e) => form.setData('content', e.target.value)}
                />
                {errors.content && <p className="form-error" role="alert">{errors.content}</p>}
            </div>

            <div className="editor-grid">
                <div className="settings-field">
                    <label htmlFor={`draft-mode-${draft.id}`}>نوع التنفيذ</label>
                    <select
                        id={`draft-mode-${draft.id}`}
                        value={form.data.execution_mode}
                        onChange={(e) => {
                            const mode = e.target.value as 'mock' | 'linkedin_api' | 'manual';
                            form.setData({
                                ...form.data,
                                execution_mode: mode,
                                destination_account_key: mode === 'linkedin_api' ? 'linkedin:personal' : `${mode}:linkedin`,
                            });
                        }}
                    >
                        <option value="mock">محاكاة محلية (Mock)</option>
                        <option value="manual">نسخ ونشر يدوي</option>
                        <option value="linkedin_api">LinkedIn الرسمي {canExternalPublish ? '(مصرّح)' : '(يحتاج إذنًا)'}</option>
                    </select>
                </div>

                <div className="settings-field">
                    <label htmlFor={`draft-sched-${draft.id}`}>موعد الجدولة (اختياري · {form.data.schedule_timezone})</label>
                    <input
                        id={`draft-sched-${draft.id}`}
                        type="datetime-local"
                        value={form.data.scheduled_for}
                        onChange={(e) => form.setData('scheduled_for', e.target.value)}
                    />
                    {errors.scheduled_for && <p className="form-error" role="alert">{errors.scheduled_for}</p>}
                </div>
            </div>

            {errors.revision && <p className="form-error" role="alert">{errors.revision}</p>}
            {errors.draft && <p className="form-error" role="alert">{errors.draft}</p>}

            <div className="draft-actions">
                <button type="submit" className="button primary small" disabled={form.processing}>حفظ كنسخة جديدة</button>
                <button type="button" className="button outline small" onClick={onClose}>إلغاء</button>
            </div>
        </form>
    );
}
