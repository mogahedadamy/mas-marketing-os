import { Head } from '@inertiajs/react';
import { Menu, PanelLeft, Settings } from 'lucide-react';
import { useState } from 'react';
import { ConversationChat } from '../components/ConversationChat';
import { ExecutionMode } from '../components/ExecutionMode';
import { KillSwitchBanner } from '../components/KillSwitchBanner';
import { Sidebar } from '../components/Sidebar';
import { WorkflowPanel } from '../components/WorkflowPanel';
import { useWorkflowPolling } from '../hooks/useWorkflowPolling';
import type { DashboardProps } from '../types/agency';
import { defaultSafetyStatus } from '../types/publishing';
import { emptyBrand, emptyProvider } from '../types/settings';
import { SettingsDialog } from '../components/settings/SettingsDialog';
import { ToastStack } from '../components/ToastStack';

export default function Dashboard({
    conversations,
    activeConversation,
    mode,
    ai,
    auth,
    flash,
    linkedin,
    brand = emptyBrand,
    brands = [],
    platforms = [],
    platformAccounts = [],
    departments = [],
    communityItems = [],
    providerSettings = emptyProvider,
    providerConnections = [],
    agentRoutes = [],
    safety = defaultSafetyStatus,
    publications = [],
    analytics,
    auditLogs = [],
    systemReadiness,
}: DashboardProps) {
    const [sidebarOpen, setSidebarOpen] = useState(false);
    const [settingsOpen, setSettingsOpen] = useState(false);
    const [openingConversation, setOpeningConversation] = useState(false);
    useWorkflowPolling(openingConversation ? null : activeConversation);

    const canExternalPublish = Boolean(
        linkedin?.capabilities?.items.some((item) => item.key === 'publish_text' && item.status === 'supported'),
    );
    const jumpToWorkflow = () => document.getElementById('workflow')?.scrollIntoView({ behavior: 'smooth', block: 'start' });

    return (
        <div className="app-shell" dir="rtl">
            <Head title="مدير الوكالة" />
            <Sidebar conversations={conversations} brands={brands} activeId={activeConversation?.id} user={auth?.user ?? null} open={sidebarOpen} onClose={() => setSidebarOpen(false)} onOpeningChange={setOpeningConversation} />
            <div className="workspace">
                <header className="topbar">
                    <div className="topbar-title">
                        <button className="icon-button mobile-menu" type="button" aria-label="فتح قائمة المحادثات" aria-expanded={sidebarOpen} aria-controls="navigation" onClick={() => setSidebarOpen(true)}><Menu size={22} /></button>
                        <strong>مدير الوكالة</strong>
                    </div>
                    <div className="topbar-actions">
                        <ExecutionMode mode={mode} ai={ai} />
                        <button className="icon-button settings-open" type="button" aria-label="إعدادات الوكالة" title="إعدادات الوكالة" onClick={() => setSettingsOpen(true)}><Settings size={20} /></button>
                        <button className="icon-button workflow-jump" type="button" aria-label="عرض المهام والموافقات" onClick={jumpToWorkflow}><PanelLeft size={20} /></button>
                    </div>
                </header>
                <KillSwitchBanner safety={safety} />
                {openingConversation ? (
                    <main className="chat-column" aria-busy="true">
                        <div className="empty-chat" role="status">جاري فتح المحادثة...</div>
                    </main>
                ) : (
                    <div className="workspace-grid">
                        <ConversationChat conversation={activeConversation} mode={mode} ai={ai} shareBrand={brand.share_with_ai} brandRevision={brand.revision} />
                        <WorkflowPanel
                            conversation={activeConversation}
                            publications={publications}
                            analytics={analytics}
                            auditLogs={auditLogs}
                            departments={departments}
                            communityItems={communityItems}
                            safety={safety}
                            canExternalPublish={canExternalPublish}
                        />
                    </div>
                )}
            </div>
            {settingsOpen && (
                <SettingsDialog
                    linkedin={linkedin}
                    brand={brand}
                    brands={brands}
                    platforms={platforms}
                    platformAccounts={platformAccounts}
                    provider={providerSettings}
                    providerConnections={providerConnections}
                    agentRoutes={agentRoutes}
                    safety={safety}
                    readiness={systemReadiness}
                    onClose={() => setSettingsOpen(false)}
                />
            )}
            <ToastStack flash={flash} />
        </div>
    );
}
