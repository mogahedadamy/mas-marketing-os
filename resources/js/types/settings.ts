export interface BrandProfile {
    profile: string;
    companies: string;
    products: string;
    positioning: string;
    tone: string;
    avoid: string;
    approved_facts: string;
    share_with_ai: boolean;
    revision: number;
    updated_at: string | null;
}

export interface ProviderUsage {
    month: string;
    attempts: number;
    reserved_cents: number;
    remaining_attempts: number;
    remaining_cents: number;
}

export interface ProviderSettings {
    enabled: boolean;
    revision: number;
    has_key: boolean;
    model: string | null;
    provider: 'openai';
    monthly_request_limit: number;
    monthly_budget_cents: number;
    per_request_cents: number;
    server_allows_live: boolean;
    source: 'owner' | 'legacy' | 'none';
    usage: ProviderUsage;
}

export const emptyBrand: BrandProfile = {
    profile: '', companies: '', products: '', positioning: '', tone: '', avoid: '', approved_facts: '',
    share_with_ai: false, revision: 0, updated_at: null,
};

export const emptyProvider: ProviderSettings = {
    enabled: false, revision: 0, has_key: false, model: null, provider: 'openai', monthly_request_limit: 0,
    monthly_budget_cents: 0, per_request_cents: 0, server_allows_live: false, source: 'none',
    usage: { month: '', attempts: 0, reserved_cents: 0, remaining_attempts: 0, remaining_cents: 0 },
};
