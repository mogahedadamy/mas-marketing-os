import { useForm } from '@inertiajs/react';
import { ShieldAlert } from 'lucide-react';
import type { SafetyStatus } from '../types/publishing';

export function KillSwitchBanner({ safety }: { safety?: SafetyStatus }) {
    const form = useForm({ paused: false });
    if (!safety?.paused) return null;

    return (
        <div className="kill-switch-banner" role="alert">
            <div className="kill-switch-text">
                <ShieldAlert size={18} aria-hidden="true" />
                <div>
                    <strong>مفتاح الإيقاف العام مفعّل — جميع العمليات الخارجية متوقفة</strong>
                    {safety.reason && <p>السبب: {safety.reason}</p>}
                    <p>القراءة المحلية وإلغاء الجدولة وحذف الربط المحلي ما زالت متاحة، ولن يُطلق المتراكم تلقائيًا عند الاستئناف.</p>
                </div>
            </div>
            <button
                type="button"
                className="button outline small"
                disabled={form.processing}
                onClick={() => form.post('/safety/kill-switch', { preserveScroll: true })}
            >
                استئناف العمليات
            </button>
        </div>
    );
}
