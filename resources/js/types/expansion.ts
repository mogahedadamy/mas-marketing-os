export interface DepartmentItem {
    id: string;
    name: string;
    role: string;
    skills: string[];
    external_permissions: string;
}

export interface CreativeBriefSlide {
    index: number;
    title: string;
    body: string;
}

export interface CreativeBrief {
    id: number;
    format: 'single_visual' | 'carousel' | 'quote_card' | 'code_snippet';
    headline: string;
    visual_direction: string;
    slides: CreativeBriefSlide[] | null;
    alt_text: string;
    image_prompt: string | null;
    source: string;
    updated_at: string | null;
}

export interface CommunityItem {
    id: number;
    platform: 'linkedin' | 'x' | 'instagram' | 'facebook';
    brand_slug: string | null;
    author_label: string;
    comment_text: string;
    classification: 'lead' | 'technical_question' | 'sensitive' | 'spam' | 'feedback';
    priority: 'high' | 'normal' | 'low';
    suggested_reply: string | null;
    status: 'pending' | 'approved' | 'copied' | 'dismissed';
    approved_at: string | null;
    copied_at: string | null;
    created_at: string | null;
}

export interface BrandItem {
    id: number;
    slug: string;
    name: string;
    tagline: string | null;
    is_default: boolean;
    profile: string;
    companies: string;
    products: string;
    positioning: string;
    tone: string;
    avoid: string;
    approved_facts: string;
    editorial_mix: Record<string, number>;
    share_with_ai: boolean;
    revision: number;
    accounts_count: number;
    updated_at: string | null;
}

export interface PlatformOverview {
    id: 'linkedin' | 'x' | 'instagram' | 'facebook';
    label: string;
    max_characters: number;
    official_api_summary: string;
    compliance_note: string;
    capabilities: {
        status?: string;
        items: Array<{
            key: string;
            label: string;
            status: string;
            required_scopes: string[];
            note: string;
        }>;
    };
}

export interface PlatformAccountItem {
    id: number;
    platform: string;
    account_key: string;
    label: string;
    handle: string | null;
    brand_id: number | null;
    brand_name: string | null;
    is_active: boolean;
}

export interface PilotChecklistItem {
    key: string;
    label: string;
    ready: boolean;
    detail: string;
}

export interface ProviderConnectionItem {
    id: number;
    label: string;
    provider_type: string;
    base_url: string | null;
    has_key: boolean;
    default_model: string | null;
    models: Array<{ id: string; label: string }>;
    is_active: boolean;
    revision: number;
}

export interface DelegationRoleInfo {
    key: string;
    label: string;
    description: string;
}

export interface AgentModelRouteItem {
    role_key: string;
    label: string;
    description: string;
    connection_id: number | null;
    connection_label: string | null;
    provider_type: string | null;
    model: string | null;
    is_enabled: boolean;
}
