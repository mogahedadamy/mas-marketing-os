import { useForm } from '@inertiajs/react';
import { AlertCircle, ArrowUp, LoaderCircle, ShieldCheck } from 'lucide-react';
import { useRef, type FormEvent, type KeyboardEvent } from 'react';
import type { AIConfiguration, AIMode } from '../types/agency';

interface ChatComposerProps {
    conversationId: number;
    mode: AIMode;
    ai: AIConfiguration;
}

export function ChatComposer({ conversationId, mode, ai }: ChatComposerProps) {
    const form = useForm({ content: '' });
    const inputRef = useRef<HTMLTextAreaElement>(null);
    const ready = mode === 'mock' || (mode === 'ai' && ai?.configured && !!ai.provider && !!ai.model);
    const isAI = mode === 'ai';
    const routeErrors = form.errors as Record<string, string | undefined>;
    const error = form.errors.content ?? (
        routeErrors.expected_mode || routeErrors.expected_provider || routeErrors.expected_model
            ? 'تغيرت إعدادات المعالجة أو تعذّر التحقق منها. حدّث الصفحة وتحقق من وضع التشغيل قبل إعادة الإرسال.'
            : undefined
    );
    const submit = (event?: FormEvent) => {
        event?.preventDefault();
        if (!ready || form.processing || !form.data.content.trim()) return;
        form.transform((data) => ({
            ...data,
            expected_mode: mode,
            expected_provider: isAI ? ai.provider : null,
            expected_model: isAI ? ai.model : null,
        }));
        form.post(`/conversations/${conversationId}/messages`, {
            preserveScroll: true,
            onSuccess: () => { form.reset('content'); inputRef.current?.focus(); },
        });
    };
    const handleKeyDown = (event: KeyboardEvent<HTMLTextAreaElement>) => {
        if (event.key === 'Enter' && !event.shiftKey && !event.nativeEvent.isComposing) {
            event.preventDefault();
            submit();
        }
    };

    return (
        <form className="composer-area" onSubmit={submit}>
            {!ready && (
                <div className="composer-notice unavailable" role="alert">
                    <AlertCircle size={16} aria-hidden="true" />
                    <span>تعذّر إرسال الطلب. اطلب من مسؤول النظام إكمال إعداد مزود الذكاء الاصطناعي ثم حاول مجددًا.</span>
                </div>
            )}
            {isAI && ready && (
                <p className="composer-notice">
                    <ShieldCheck size={15} aria-hidden="true" />
                    <span>عند الإرسال، ستُرسل رسالتك لمعالجتها عبر <bdi>{ai.provider} / {ai.model}</bdi>. لا تضع فيها كلمات مرور أو مفاتيح API.</span>
                </p>
            )}
            <div className="composer">
                <label className="sr-only" htmlFor="message">رسالتك إلى مدير الوكالة</label>
                <textarea id="message" ref={inputRef} dir="auto" rows={2} maxLength={4000}
                    placeholder="اطلب خطة محتوى، مسودة منشور، أو حملة تسويقية..."
                    value={form.data.content} onChange={(event) => form.setData('content', event.target.value)}
                    onKeyDown={handleKeyDown} disabled={form.processing} aria-invalid={!!error} />
                <div className="composer-tools">
                    <span className="composer-policy"><ShieldCheck size={15} /> {isAI ? 'ذكاء اصطناعي · موافقة بشرية' : 'محاكاة · موافقة بشرية'}</span>
                    <button className="button send-button" type="submit" disabled={!ready || form.processing || !form.data.content.trim()} aria-label="إرسال الرسالة">
                        {form.processing ? <LoaderCircle size={22} className="spinner" /> : <ArrowUp size={22} />}
                    </button>
                </div>
            </div>
            {error && <p className="form-error" role="alert">{error}</p>}
        </form>
    );
}
