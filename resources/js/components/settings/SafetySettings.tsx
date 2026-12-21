import { useForm } from '@inertiajs/react';
import { Clock, ShieldAlert, ShieldCheck } from 'lucide-react';
import type { SafetyStatus, SystemReadinessReport } from '../../types/publishing';
import { SystemReadinessCard } from './SystemReadinessCard';

const COMMON_TIMEZONES = [
    'Africa/Khartoum',
    'Asia/Riyadh',
    'Asia/Dubai',
    'Africa/Cairo',
    'UTC',
    'Europe/London',
    'America/New_York',
    'America/Los_Angeles',
];

export function SafetySettings({ safety, readiness }: { safety: SafetyStatus; readiness?: SystemReadinessReport }) {
    const pauseForm = useForm({
        paused: !safety.paused,
        reason: safety.reason ?? '',
    });
    const tzForm = useForm({ timezone: safety.timezone || 'UTC' });

    const togglePause = () => {
        pauseForm.transform((data) => ({
            paused: !safety.paused,
            reason: !safety.paused ? data.reason : null,
        }));
        pauseForm.post('/safety/kill-switch', { preserveScroll: true });
    };

    return (
        <div className="settings-form">
            <section className={`safety-card ${safety.paused ? 'paused' : 'active'}`} aria-label="مفتاح الإيقاف العام">
                <div className="safety-heading">
                    {safety.paused ? <ShieldAlert size={18} /> : <ShieldCheck size={18} />}
                    <strong>{safety.paused ? 'العمليات الخارجية موقوفة حاليًا' : 'العمليات الخارجية غير موقوفة بمفتاح الطوارئ'}</strong>
                </div>
                <p className="settings-description">{safety.scope || 'يوقف جميع العمليات الخارجية المعلقة دون إلغاء القراءة المحلية أو إطلاق المتراكم تلقائيًا عند الاستئناف.'}</p>
                {!safety.paused && (
                    <div className="settings-field">
                        <label htmlFor="kill-reason">سبب الإيقاف (اختياري)</label>
                        <input
                            id="kill-reason"
                            type="text"
                            maxLength={240}
                            value={pauseForm.data.reason}
                            onChange={(e) => pauseForm.setData('reason', e.target.value)}
                            placeholder="مثال: مراجعة الصلاحيات أو توقف مؤقت"
                        />
                    </div>
                )}
                <button
                    type="button"
                    className={`button ${safety.paused ? 'primary' : 'outline'}`}
                    disabled={pauseForm.processing}
                    onClick={togglePause}
                >
                    {safety.paused ? 'استئناف العمليات الخارجية' : 'تفعيل الإيقاف الفوري لكل العمليات الخارجية'}
                </button>
            </section>

            <form
                className="settings-fieldset"
                onSubmit={(e) => {
                    e.preventDefault();
                    tzForm.post('/safety/timezone', { preserveScroll: true });
                }}
            >
                <legend><Clock size={15} aria-hidden="true" /> المنطقة الزمنية للجدولة</legend>
                <p className="settings-description">تُعرض المواعيد بتوقيتك المحدد وتُحفظ داخليًا بصيغة UTC.</p>
                <div className="settings-field">
                    <label htmlFor="owner-timezone">المنطقة الزمنية (IANA)</label>
                    <select
                        id="owner-timezone"
                        value={tzForm.data.timezone}
                        onChange={(e) => tzForm.setData('timezone', e.target.value)}
                    >
                        {!COMMON_TIMEZONES.includes(tzForm.data.timezone) && (
                            <option value={tzForm.data.timezone}>{tzForm.data.timezone}</option>
                        )}
                        {COMMON_TIMEZONES.map((tz) => (
                            <option key={tz} value={tz}>{tz}</option>
                        ))}
                    </select>
                    {tzForm.errors.timezone && <p className="form-error" role="alert">{tzForm.errors.timezone}</p>}
                </div>
                <div className="settings-save">
                    <button type="submit" className="button primary small" disabled={tzForm.processing}>حفظ المنطقة الزمنية</button>
                </div>
            </form>

            <SystemReadinessCard readiness={readiness} />
        </div>
    );
}
