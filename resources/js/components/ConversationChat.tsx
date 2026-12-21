import { useForm } from '@inertiajs/react';
import { Bot, ChevronDown, MessageCircle, Plus } from 'lucide-react';
import { useEffect, useRef } from 'react';
import type { AIConfiguration, AIMode, ChatMessage, Conversation } from '../types/agency';
import { ChatComposer } from './ChatComposer';
import { intentLabels } from './IntentPicker';

function formatMessageTime(date: string): string {
    const timestamp = new Date(date);
    return Number.isNaN(timestamp.getTime()) ? '' : new Intl.DateTimeFormat('ar-SD', { hour: 'numeric', minute: '2-digit' }).format(timestamp);
}

function Message({ message }: { message: ChatMessage }) {
    const owner = ['user', 'owner', 'human'].includes(message.role);
    const role = owner ? 'أنت' : ['assistant', 'cmo', 'agent'].includes(message.role) ? 'مدير الوكالة' : message.role;
    return (
        <article className={`message ${owner ? 'owner-message' : 'agency-message'}`}>
            <span className={`avatar ${owner ? 'avatar-owner' : 'avatar-bot'}`}>
                {owner ? 'أ' : <Bot size={20} />}
            </span>
            <div className="message-body">
                <div className="message-meta">
                    <strong>{role}</strong><time dateTime={message.created_at}>{formatMessageTime(message.created_at)}</time>
                    {!owner && message.intent === 'dialogue' && <span className="message-source">حوار بالذكاء الاصطناعي</span>}
                    {!owner && message.source === 'local' && <span className="message-source">محلي · {message.intent ? intentLabels[message.intent] : 'رد الوكالة'}</span>}
                </div>
                <p className="message-copy" dir="auto">{message.content}</p>
            </div>
        </article>
    );
}

interface ConversationChatProps {
    conversation: Conversation | null;
    mode: AIMode;
    ai: AIConfiguration;
    shareBrand: boolean;
    brandRevision: number;
}

export function ConversationChat({ conversation, mode, ai, shareBrand, brandRevision }: ConversationChatProps) {
    const create = useForm({ title: '' });
    const endRef = useRef<HTMLDivElement>(null);
    const logRef = useRef<HTMLDivElement>(null);
    const lastMessageId = conversation?.messages.at(-1)?.id;
    const scrollToBottom = () => { endRef.current?.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); };
    useEffect(() => {
        if (logRef.current) logRef.current.scrollTop = logRef.current.scrollHeight;
    }, [conversation?.id, lastMessageId]);

    if (!conversation) {
        return (
            <main className="chat-column no-conversation">
                <div className="empty-chat">
                    <span className="empty-icon"><MessageCircle size={34} strokeWidth={1.7} /></span>
                    <h1>كيف نبدأ اليوم؟</h1>
                    <p>مدير الوكالة معك. ابدأ محادثة للعمل على المحتوى والخطط التسويقية ومراجعة المسودات.</p>
                    <button type="button" className="button primary" disabled={create.processing} onClick={() => create.post('/conversations')}>
                        <Plus size={18} /> {create.processing ? 'جاري الإنشاء...' : 'ابدأ محادثة'}
                    </button>
                    {create.errors.title && <p role="alert" className="form-error">{create.errors.title}</p>}
                </div>
            </main>
        );
    }

    return (
        <main className="chat-column" aria-label="المحادثة مع مدير الوكالة">
            <div className="chat-heading">
                <div><p className="chat-context"><span className="status-dot" /> الوكالة الرقمية</p><h1 dir="auto">{conversation.title || 'محادثة جديدة'}</h1></div>
                {conversation.messages.length > 0 && <button className="icon-button" type="button" aria-label="انتقل إلى أحدث رسالة" onClick={scrollToBottom}><ChevronDown size={21} /></button>}
            </div>
            <details key={conversation.id} className="thread-note">
                <summary>ذاكرة المحادثة {conversation.private_note ? '· ملاحظة محفوظة' : ''}</summary>
                {conversation.private_note && <p dir="auto">{conversation.private_note}</p>}
                <p>اكتب «تذكر أن جمهوري من المطورين» لحفظ ملاحظة واحدة أو استبدالها، و«امسح الذاكرة» لحذفها.
                    تُستخدم في التخطيط المحلي فقط. حذفها يُبقي الخطط السابقة.</p>
            </details>
            <div className="chat-log" ref={logRef} role="log" aria-label="الرسائل" aria-live="polite">
                {conversation.messages.length === 0 && (
                    <div className="empty-chat small-empty">
                        <span className="empty-icon"><Bot size={32} strokeWidth={1.7} /></span>
                        <h2>معك مدير وكالة MAS</h2>
                        <p>اطلب صناعة محتوى أو خطة أو استشارة، أو اسأل عن حالة العمل. ستبقى أنت صاحب قرار الموافقة على المسودات.</p>
                    </div>
                )}
                {conversation.messages.map((message) => <Message key={message.id} message={message} />)}
                <div ref={endRef} />
            </div>
            <ChatComposer key={conversation.id} conversationId={conversation.id} mode={mode} ai={ai} shareBrand={shareBrand} brandRevision={brandRevision} />
        </main>
    );
}
