import { useForm } from '@inertiajs/react';
import { AlertCircle, ArrowUp, LoaderCircle, ShieldCheck } from 'lucide-react';
import { useRef, useState, type FormEvent, type KeyboardEvent } from 'react';
import type { AIConfiguration, AIMode, RequestIntent } from '../types/agency';
import { IntentPicker } from './IntentPicker';

interface ChatComposerProps {
    conversationId: number;
    mode: AIMode;
    ai: AIConfiguration;
    shareBrand: boolean;
    brandRevision: number;
}

export function ChatComposer({ conversationId, mode, ai, shareBrand, brandRevision }: ChatComposerProps) {
    const form = useForm({ content: '', intent: 'auto' as RequestIntent });
    const inputRef = useRef<HTMLTextAreaElement>(null);
    const providerReady = mode === 'mock' || (mode === 'ai' && ai?.configured && !!ai.provider && !!ai.model);
    const isAI = mode === 'ai';
    const dialogue = form.data.intent === 'dialogue';
    const [approval, setApproval] = useState<string | null>(null);
    const approved = !!ai?.settings_version && approval === ai.settings_version;
    const isLocal = !['auto', 'content', 'dialogue'].includes(form.data.intent);
    const canSend = dialogue ? isAI && providerReady && approved : form.data.intent !== 'content' || providerReady;
    const routeErrors = form.errors as Record<string, string | undefined>;
    const error = form.errors.content ?? form.errors.intent ?? routeErrors.dialogue_consent ?? (
        routeErrors.expected_mode || routeErrors.expected_provider || routeErrors.expected_model || routeErrors.expected_settings_version || routeErrors.expected_brand_revision
            ? 'تغيرت إعدادات المعالجة أو تعذّر التحقق منها. حدّث الصفحة وتحقق من وضع التشغيل قبل إعادة الإرسال.'
            : undefined
    );
    const submit = (event?: FormEvent) => {
        event?.preventDefault();
        if (!canSend || form.processing || !form.data.content.trim()) return;
        form.transform((data) => ({
            ...data,
            ...(dialogue ? { dialogue_consent: approved } : {}),
            expected_mode: mode,
            expected_provider: isAI ? ai.provider : null,
            expected_model: isAI ? ai.model : null,
            expected_settings_version: isAI ? ai.settings_version ?? null : null,
            expected_brand_revision: brandRevision,
        }));
        form.post(`/conversations/${conversationId}/messages`, {
            preserveScroll: true,
            onFinish: () => setApproval(null),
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
            {dialogue && (
                isAI && providerReady && ai.settings_version
                    ? <label className="composer-notice">
                        <input type="checkbox" checked={approved} disabled={form.processing}
                            onChange={(event) => setApproval(event.target.checked ? ai.settings_version ?? null : null)} />
                        <span>أوافق على إرسال رسالتي وما يصل إلى آخر ٣ تبادلات حوارية هنا إلى <bdi>{ai.provider} / {ai.model}</bdi> لردّ واحد يُحتسب من الحصة. لا تُرفق الملاحظة الخاصة أو ذاكرة العلامة.</span>
                    </label>
                    : <p className="composer-notice unavailable">يتطلب الحوار تفعيل المزوّد على الخادم وإعداد المفتاح والنموذج والميزانية.</p>
            )}
            {!dialogue && !providerReady && !isLocal && (
                <div className="composer-notice unavailable" role="alert">
                    <AlertCircle size={16} aria-hidden="true" />
                    <span>{form.data.intent === 'content'
                        ? 'صناعة المحتوى غير متاحة قبل استكمال إعداد مزود الذكاء الاصطناعي. اختر نوع طلب آخر أو راجع الإعدادات.'
                        : 'الطلبات المحلية متاحة. إذا احتاج طلبك إلى صناعة محتوى بالذكاء الاصطناعي فسيطلب النظام استكمال إعداد المزود.'}</span>
                </div>
            )}
            {!dialogue && isAI && providerReady && !isLocal && (
                <p className="composer-notice">
                    <ShieldCheck size={15} aria-hidden="true" />
                    <span>إذا صُنّف الطلب كصناعة محتوى، قد تُرسل رسالتك{shareBrand ? ' وذاكرة علامتك التي وافقت على مشاركتها' : ' دون ذاكرة علامتك'} لمعالجتها عبر <bdi>{ai.provider} / {ai.model}</bdi>. لا تضع فيها كلمات مرور أو مفاتيح API.</span>
                </p>
            )}
            <div className="composer">
                <label className="sr-only" htmlFor="message">رسالتك إلى مدير الوكالة</label>
                <textarea id="message" ref={inputRef} dir="auto" rows={2} maxLength={4000}
                    placeholder="اطلب محتوى، خطة، استشارة أو متابعة لحالة العمل..."
                    value={form.data.content} onChange={(event) => form.setData('content', event.target.value)}
                    onKeyDown={handleKeyDown} disabled={form.processing} aria-invalid={!!error} />
                <div className="composer-tools">
                    <div className="composer-options">
                        <IntentPicker value={form.data.intent} disabled={form.processing} onChange={(intent) => { setApproval(null); form.setData('intent', intent); form.clearErrors(); }} />
                        <span className="composer-policy"><ShieldCheck size={14} aria-hidden="true" /> {dialogue ? 'رد فقط دون نشر' : isLocal ? 'معالجة محلية' : isAI ? 'المحتوى يحتاج موافقة بشرية' : 'محاكاة · موافقة بشرية'}</span>
                    </div>
                    <button className="button send-button" type="submit" disabled={!canSend || form.processing || !form.data.content.trim()} aria-label="إرسال الرسالة">
                        {form.processing ? <LoaderCircle size={22} className="spinner" /> : <ArrowUp size={22} />}
                    </button>
                </div>
            </div>
            {error && <p className="form-error" role="alert">{error}</p>}
        </form>
    );
}
