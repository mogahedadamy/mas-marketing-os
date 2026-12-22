import { AlertCircle, CheckCircle2, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { SharedPageProps } from '../types/agency';

interface ToastItem {
    id: number;
    tone: 'success' | 'error';
    message: string;
}

export function ToastStack({ flash }: Pick<SharedPageProps, 'flash'>) {
    const [toasts, setToasts] = useState<ToastItem[]>([]);

    useEffect(() => {
        const message = flash?.error ?? flash?.success;
        if (!message) return;
        const tone: 'success' | 'error' = flash?.error ? 'error' : 'success';
        const id = Date.now();
        setToasts((prev) => [...prev.slice(-2), { id, tone, message }]);
        if (tone === 'success') {
            const timer = window.setTimeout(() => {
                setToasts((prev) => prev.filter((item) => item.id !== id));
            }, 6000);
            return () => window.clearTimeout(timer);
        }
        return undefined;
    }, [flash?.success, flash?.error]);

    if (toasts.length === 0) return null;

    return (
        <div className="toast-stack" aria-live="polite" dir="rtl">
            {toasts.map((toast) => (
                <div key={toast.id} className={`toast-card is-${toast.tone}`} role={toast.tone === 'error' ? 'alert' : 'status'}>
                    {toast.tone === 'error' ? <AlertCircle size={17} aria-hidden="true" /> : <CheckCircle2 size={17} aria-hidden="true" />}
                    <span>{toast.message}</span>
                    <button
                        type="button"
                        className="toast-close"
                        aria-label="إغلاق التنبيه"
                        onClick={() => setToasts((prev) => prev.filter((item) => item.id !== toast.id))}
                    >
                        <X size={14} />
                    </button>
                </div>
            ))}
        </div>
    );
}
