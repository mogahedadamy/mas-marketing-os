import { useForm } from '@inertiajs/react';
import { ArrowUp, LoaderCircle, ShieldCheck } from 'lucide-react';
import { useRef, type FormEvent, type KeyboardEvent } from 'react';

interface ChatComposerProps {
    conversationId: number;
}

export function ChatComposer({ conversationId }: ChatComposerProps) {
    const form = useForm({ content: '' });
    const inputRef = useRef<HTMLTextAreaElement>(null);
    const submit = (event?: FormEvent) => {
        event?.preventDefault();
        if (form.processing || !form.data.content.trim()) return;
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
            <div className="composer">
                <label className="sr-only" htmlFor="message">رسالتك إلى مدير الوكالة</label>
                <textarea id="message" ref={inputRef} dir="auto" rows={2} maxLength={4000}
                    placeholder="اطلب خطة محتوى، مسودة منشور، أو حملة تسويقية..."
                    value={form.data.content} onChange={(event) => form.setData('content', event.target.value)}
                    onKeyDown={handleKeyDown} disabled={form.processing} aria-invalid={!!form.errors.content} />
                <div className="composer-tools">
                    <span className="composer-policy"><ShieldCheck size={15} /> محاكاة · موافقة بشرية</span>
                    <button className="button send-button" type="submit" disabled={form.processing || !form.data.content.trim()} aria-label="إرسال الرسالة">
                        {form.processing ? <LoaderCircle size={22} className="spinner" /> : <ArrowUp size={22} />}
                    </button>
                </div>
            </div>
            {form.errors.content && <p className="form-error" role="alert">{form.errors.content}</p>}
        </form>
    );
}
