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

export type AIMode = 'mock' | 'ai';

export interface AIConfiguration {
    configured: boolean;
    provider: string | null;
    model: string | null;
}

export interface AIProvenance {
    ai_mode: AIMode;
    ai_provider: string | null;
    ai_model: string | null;
}

export interface AgencyTask extends AIProvenance {
    id: number;
    department: string;
    status: string;
    summary: string;
    run_id: number;
    run_status: string;
    run_error: string | null;
    result?: string | null;
    skill_key: string;
    skill_version: string;
}

export interface Draft extends AIProvenance {
    id: number;
    run_id: number;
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
    mode: AIMode;
    ai: AIConfiguration;
}
