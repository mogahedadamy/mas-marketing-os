import { router } from '@inertiajs/react';
import { useEffect } from 'react';
import type { Conversation } from '../types/agency';

// Refresh only server-owned workflow data while a background job remains unfinished.
export function useWorkflowPolling(conversation: Conversation | null) {
    const hasPendingWork = !!conversation && (
        conversation.tasks.some((task) => ['queued', 'running', 'processing'].includes(task.run_status || task.status)) ||
        conversation.drafts.some((draft) => draft.status === 'publishing')
    );
    const conversationId = conversation?.id;

    useEffect(() => {
        if (!hasPendingWork || !conversationId) return;
        let inFlight = false;
        let disposed = false;
        const id = window.setInterval(() => {
            if (disposed || inFlight || document.visibilityState !== 'visible') return;
            inFlight = true;
            router.reload({
                only: ['activeConversation', 'mode', 'ai', 'brand', 'providerSettings', 'linkedin', 'safety', 'publications', 'analytics', 'auditLogs'],
                onFinish: () => { inFlight = false; },
            });
        }, 2500);
        return () => {
            disposed = true;
            window.clearInterval(id);
        };
    }, [conversationId, hasPendingWork]);
}
