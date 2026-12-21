import { Link, useForm } from '@inertiajs/react';
import { LogOut, MessageSquare, Plus, X } from 'lucide-react';
import { BrandMark } from './BrandMark';
import type { ConversationSummary, SharedPageProps } from '../types/agency';
import type { BrandItem } from '../types/expansion';

interface SidebarProps {
    conversations: ConversationSummary[];
    brands?: BrandItem[];
    activeId?: number;
    user: NonNullable<SharedPageProps['auth']>['user'];
    open: boolean;
    onClose: () => void;
    onOpeningChange: (opening: boolean) => void;
}

export function Sidebar({ conversations, brands = [], activeId, user, open, onClose, onOpeningChange }: SidebarProps) {
    const create = useForm<{ title: string; brand_id: string }>({ title: '', brand_id: '' });
    const logout = useForm({});
    const newConversation = () => create.post('/conversations', {
        onStart: () => onOpeningChange(true),
        onSuccess: onClose,
        onFinish: () => onOpeningChange(false),
    });

    return (
        <>
            {open && <button className="sidebar-backdrop" aria-label="إغلاق القائمة" onClick={onClose} />}
            <aside className={`sidebar ${open ? 'sidebar-open' : ''}`} id="navigation" aria-label="المحادثات">
                <div className="sidebar-top">
                    <BrandMark />
                    <button className="icon-button sidebar-close" onClick={onClose} aria-label="إغلاق القائمة"><X size={21} /></button>
                </div>
                {brands.length > 0 && (
                    <div className="brand-select-sidebar">
                        <label htmlFor="new-chat-brand" className="sr-only">العلامة للمحادثة الجديدة</label>
                        <select
                            id="new-chat-brand"
                            value={create.data.brand_id}
                            onChange={(e) => create.setData('brand_id', e.target.value)}
                        >
                            <option value="">العلامة الرئيسية</option>
                            {brands.map((brand) => (
                                <option key={brand.id} value={String(brand.id)}>{brand.name}</option>
                            ))}
                        </select>
                    </div>
                )}
                <button className="button primary new-chat" type="button" onClick={newConversation} disabled={create.processing}>
                    <Plus size={19} /> {create.processing ? 'جاري الإنشاء...' : 'محادثة جديدة'}
                </button>
                <nav className="history" aria-label="سجل المحادثات">
                    <h2>المحادثات</h2>
                    {conversations.length === 0 ? <p className="empty-history">لا توجد محادثات بعد</p> : conversations.map((conversation) => (
                        <Link
                            key={conversation.id}
                            href={`/?conversation=${conversation.id}`}
                            className={`history-link ${activeId === conversation.id ? 'is-active' : ''}`}
                            aria-current={activeId === conversation.id ? 'page' : undefined}
                            onClick={onClose}
                            onStart={() => onOpeningChange(true)}
                            onFinish={() => onOpeningChange(false)}
                        >
                            <MessageSquare size={17} />
                            <span dir="auto">{conversation.title || 'محادثة جديدة'}</span>
                        </Link>
                    ))}
                    {create.errors.title && <p role="alert" className="form-error">{create.errors.title}</p>}
                </nav>
                <div className="sidebar-footer">
                    <div className="user-box"><span className="avatar avatar-owner">{user?.name?.trim().charAt(0) || 'م'}</span><span className="user-name"><strong dir="auto">{user?.name ?? 'المالك'}</strong><small>مساحتك الشخصية</small></span></div>
                    <button className="icon-button logout-button" onClick={() => logout.post('/logout')} disabled={logout.processing} aria-label="تسجيل الخروج"><LogOut size={19} /></button>
                </div>
            </aside>
        </>
    );
}
