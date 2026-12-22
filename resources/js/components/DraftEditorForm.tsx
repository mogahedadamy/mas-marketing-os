import { LinkedInMedia } from './LinkedInMedia';
import { useForm } from '@inertiajs/react';
import type { Draft } from '../types/agency';

const PLATFORM_LIMITS: Record<string, { label: string; max: number }> = {
    linkedin: { label: 'LinkedIn', max: 3000 },
    x: { label: 'X (Twitter)', max: 280 },
    instagram: { label: 'Instagram', max: 2200 },
    facebook: { label: 'Facebook Pages', max: 5000 },
};

interface DraftEditorFormProps {
    draft: Draft;
    defaultTimezone: string;
    canExternalPublish: boolean;
    onClose: () => void;
}

export function DraftEditorForm({ draft, defaultTimezone, canExternalPublish, onClose }: DraftEditorFormProps) {
    const initialPlatform = draft.destination_platform ?? 'linkedin';
    const form = useForm({
        revision: draft.revision,
        media: draft.attachments?.map(item => item.id) ?? [],
        content: draft.content,
        destination_platform: initialPlatform,
        execution_mode: draft.execution_mode ?? 'mock',
        destination_account_key: draft.destination_account_key?.startsWith('linkedin:personal:') ? 'linkedin:personal' : draft.destination_account_key ?? `mock:${initialPlatform}`,
        scheduled_for: '',
        schedule_timezone: draft.schedule_timezone ?? defaultTimezone ?? 'UTC',
        change_note: '',
    });

    const limit = PLATFORM_LIMITS[form.data.destination_platform] ?? PLATFORM_LIMITS.linkedin;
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
                <label htmlFor={`draft-platform-${draft.id}`}>المنصة المستهدفة</label>
                <select
                    id={`draft-platform-${draft.id}`}
                    value={form.data.destination_platform}
                    onChange={(e) => {
                        const platform = e.target.value;
                        const mode = platform !== 'linkedin' && form.data.execution_mode === 'linkedin_api'
                            ? 'manual'
                            : form.data.execution_mode;
                        form.setData({
                            ...form.data,
                            destination_platform: platform,
                            execution_mode: mode,
                            destination_account_key: mode === 'linkedin_api' ? 'linkedin:personal' : `${mode}:${platform}`,
                        });
                    }}
                >
                    {Object.entries(PLATFORM_LIMITS).map(([id, meta]) => (
                        <option key={id} value={id}>{meta.label} (حد {meta.max} حرف)</option>
                    ))}
                </select>
            </div>
            <div className="settings-field">
                <label htmlFor={`draft-content-${draft.id}`}>نص المنشور</label>
                <textarea
                    id={`draft-content-${draft.id}`}
                    rows={4}
                    maxLength={limit.max}
                    value={form.data.content}
                    onChange={(e) => form.setData('content', e.target.value)}
                />
                <small className="field-limit">{form.data.content.length} / {limit.max}</small>
                {errors.content && <p className="form-error" role="alert">{errors.content}</p>}
            </div>

            {(form.data.destination_platform === 'linkedin' || form.data.media.length > 0) && (
                <LinkedInMedia ids={form.data.media} select={ids => form.setData('media', ids)} existing={draft.attachments ?? []} />
            )}
            {errors.media && <p role="alert">{errors.media}</p>}
            {form.data.execution_mode === 'linkedin_api' && <div className="settings-field">
                <label>وجهة LinkedIn
                    <select value={form.data.destination_account_key.startsWith('linkedin:org:') ? 'org' : 'person'}
                        onChange={e => form.setData('destination_account_key', e.target.value === 'org' ? 'linkedin:org:' : 'linkedin:personal')}>
                        <option value="person">الحساب الشخصي</option>
                        <option value="org">صفحة شركة أديرها</option>
                    </select>
                </label>
                {form.data.destination_account_key.startsWith('linkedin:org:') &&
                    <label>رقم صفحة الشركة · يلزم دور مدير معتمد
                        <input required pattern="[1-9][0-9]{0,18}" inputMode="numeric" dir="ltr"
                            value={form.data.destination_account_key.slice(13)}
                            onChange={e => form.setData('destination_account_key', 'linkedin:org:' + e.target.value)} />
                    </label>}
            </div>}
            <div className="editor-grid">
                <div className="settings-field">
                    <label htmlFor={`draft-mode-${draft.id}`}>نوع التنفيذ</label>
                    <select
                        id={`draft-mode-${draft.id}`}
                        value={form.data.execution_mode}
                        onChange={(e) => {
                            const mode = e.target.value as 'mock' | 'linkedin_api' | 'manual';
                            const platform = form.data.destination_platform;
                            form.setData({
                                ...form.data,
                                execution_mode: mode,
                                destination_account_key: mode === 'linkedin_api' ? 'linkedin:personal' : `${mode}:${platform}`,
                            });
                        }}
                    >
                        <option value="mock">محاكاة محلية (Mock)</option>
                        <option value="manual">نسخ ونشر يدوي</option>
                        {form.data.destination_platform === 'linkedin' && (
                            <option value="linkedin_api">LinkedIn الرسمي {canExternalPublish ? '(مصرّح)' : '(يحتاج إذنًا)'}</option>
                        )}
                    </select>
                    {errors.execution_mode && <p className="form-error" role="alert">{errors.execution_mode}</p>}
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
