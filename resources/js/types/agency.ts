export interface ConversationSummary {
    id: number;
    title: string;
}

export interface ChatMessage {
    id: number;
    role: string;
    content: string;
    created_at: string;
}

export interface AgencyTask {
    id: number;
    department: string;
    status: string;
    summary: string;
}

export interface Draft {
    id: number;
    revision: number;
    content: string;
    status: string;
    created_at: string;
}

export interface Conversation extends ConversationSummary {
    messages: ChatMessage[];
    tasks: AgencyTask[];
    drafts: Draft[];
}

export interface SharedPageProps extends Record<string, unknown> {
    auth?: { user: { id: number; name: string } | null };
    flash?: { success?: string | null; error?: string | null };
}

export interface DashboardProps extends SharedPageProps {
    conversations: ConversationSummary[];
    activeConversation: Conversation | null;
    mode: string;
}
