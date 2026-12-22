import type {
    AgentModelRouteItem,
    BrandItem,
    CommunityItem,
    CreativeBrief,
    DelegationRoleInfo,
    DepartmentItem,
    PlatformAccountItem,
    PlatformOverview,
    ProviderConnectionItem,
} from './expansion';
import type { BrandProfile, ProviderSettings } from './settings';

export type RequestIntent = 'auto' | 'dialogue' | 'content' | 'strategy' | 'status' | 'advice';
export type ResolvedIntent = Exclude<RequestIntent, 'auto'> | 'clarify' | 'unsupported' | 'memory';

export interface ConversationSummary {
    id: number;
    title: string;
    brand_id?: number | null;
    brand_name?: string | null;
}

export interface ChatMessage {
    id: number;
    role: string;
    content: string;
    created_at: string;
    intent?: ResolvedIntent;
    source?: 'pipeline' | 'local';
}

export type AIMode = 'mock' | 'ai';

export interface AIConfiguration {
    configured: boolean;
    provider: string | null;
    model: string | null;
    settings_version?: string | null;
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

import type { AnalyticsSummary, AuditLogEntry, DraftVersionItem, PublicationRecord, SafetyStatus, SystemReadinessReport } from './publishing';

export interface Draft extends AIProvenance {
    id: number;
    run_id: number;
    revision: number;
    content: string;
    caption?: string | null;
    hashtags?: string[];
    poster_url?: string | null;
    poster_dimensions?: string | null;
    poster_design_type?: string | null;
    poster_language?: string | null;
    poster_source?: string | null;
    poster_model?: string | null;
    status: string;
    attachments?: { id: number; mime: string }[];
    destination_platform?: string;
    destination_account_key?: string;
    destination_account_label?: string;
    execution_mode?: 'mock' | 'linkedin_api' | 'manual';
    scheduled_for?: string | null;
    schedule_timezone?: string;
    approval_hash_prefix?: string | null;
    creative_brief?: CreativeBrief | null;
    versions?: DraftVersionItem[];
    created_at: string;
}

export interface Conversation extends ConversationSummary {
    private_note?: string | null;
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
    brand?: BrandProfile;
    brands?: BrandItem[];
    platforms?: PlatformOverview[];
    platformAccounts?: PlatformAccountItem[];
    departments?: DepartmentItem[];
    communityItems?: CommunityItem[];
    linkedin?: import('../components/settings/LinkedInSettings').LinkedInStatus;
    providerSettings?: ProviderSettings;
    providerConnections?: ProviderConnectionItem[];
    delegationRoles?: DelegationRoleInfo[];
    agentRoutes?: AgentModelRouteItem[];
    safety?: SafetyStatus;
    publications?: PublicationRecord[];
    analytics?: AnalyticsSummary;
    auditLogs?: AuditLogEntry[];
    systemReadiness?: SystemReadinessReport;
}
