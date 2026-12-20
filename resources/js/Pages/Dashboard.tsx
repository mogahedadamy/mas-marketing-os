import { Head } from '@inertiajs/react';
import { Menu, PanelLeft } from 'lucide-react';
import { useState } from 'react';
import { ConversationChat } from '../components/ConversationChat';
import { ExecutionMode } from '../components/ExecutionMode';
import { FlashNotice } from '../components/FlashNotice';
import { Sidebar } from '../components/Sidebar';
import { WorkflowPanel } from '../components/WorkflowPanel';
import { useWorkflowPolling } from '../hooks/useWorkflowPolling';
import type { DashboardProps } from '../types/agency';

export default function Dashboard({ conversations, activeConversation, mode, ai, auth, flash }: DashboardProps) {
    const [sidebarOpen, setSidebarOpen] = useState(false);
    const [openingConversation, setOpeningConversation] = useState(false);
    useWorkflowPolling(openingConversation ? null : activeConversation);

    const jumpToWorkflow = () => document.getElementById('workflow')?.scrollIntoView({ behavior: 'smooth', block: 'start' });

    return (
        <div className="app-shell" dir="rtl">
            <Head title="مدير الوكالة" />
            <Sidebar conversations={conversations} activeId={activeConversation?.id} user={auth?.user ?? null} open={sidebarOpen} onClose={() => setSidebarOpen(false)} onOpeningChange={setOpeningConversation} />
            <div className="workspace">
                <header className="topbar">
                    <div className="topbar-title">
                        <button className="icon-button mobile-menu" type="button" aria-label="فتح قائمة المحادثات" aria-expanded={sidebarOpen} aria-controls="navigation" onClick={() => setSidebarOpen(true)}><Menu size={22} /></button>
                        <strong>مدير الوكالة</strong>
                    </div>
                    <div className="topbar-actions">
                        <ExecutionMode mode={mode} ai={ai} />
                        <button className="icon-button workflow-jump" type="button" aria-label="عرض المهام والموافقات" onClick={jumpToWorkflow}><PanelLeft size={20} /></button>
                    </div>
                </header>
                <FlashNotice flash={flash} />
                {openingConversation ? (
                    <main className="chat-column" aria-busy="true">
                        <div className="empty-chat" role="status">جاري فتح المحادثة...</div>
                    </main>
                ) : (
                    <div className="workspace-grid">
                        <ConversationChat conversation={activeConversation} mode={mode} ai={ai} />
                        <WorkflowPanel conversation={activeConversation} />
                    </div>
                )}
            </div>
        </div>
    );
}
