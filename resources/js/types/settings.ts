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

export type ProviderId = 'openai' | 'gemini' | 'anthropic' | 'openrouter' | 'groq';

export interface ProviderModelOption {
    id: string;
    label: string;
}

export interface ProviderCatalogItem {
    id: ProviderId;
    label: string;
    key_placeholder: string;
    models_endpoint: string;
    fallback_models: ProviderModelOption[];
}

export interface ProviderSettings {
    enabled: boolean;
    revision: number;
    has_key: boolean;
    model: string | null;
    provider: ProviderId;
    providers?: ProviderCatalogItem[];
    fallback_models?: ProviderModelOption[];
    monthly_request_limit: number;
    monthly_budget_cents: number;
    per_request_cents: number;
    server_allows_live: boolean;
    source: 'owner' | 'legacy' | 'none';
    usage: ProviderUsage;
}

export const defaultProviders: ProviderCatalogItem[] = [
    {
        id: 'openai',
        label: 'OpenAI',
        key_placeholder: 'sk-...',
        models_endpoint: 'https://api.openai.com/v1/models',
        fallback_models: [
            { id: 'gpt-4o-mini', label: 'GPT-4o mini' },
            { id: 'gpt-4.1-mini', label: 'GPT-4.1 mini' },
            { id: 'gpt-4.1', label: 'GPT-4.1' },
        ],
    },
    {
        id: 'gemini',
        label: 'Google Gemini',
        key_placeholder: 'AIza...',
        models_endpoint: 'https://generativelanguage.googleapis.com/v1beta/models',
        fallback_models: [
            { id: 'gemini-2.5-flash', label: 'Gemini 2.5 Flash' },
            { id: 'gemini-2.5-pro', label: 'Gemini 2.5 Pro' },
        ],
    },
    {
        id: 'anthropic',
        label: 'Anthropic Claude',
        key_placeholder: 'sk-ant-...',
        models_endpoint: 'https://api.anthropic.com/v1/models',
        fallback_models: [
            { id: 'claude-sonnet-4-20250514', label: 'Claude Sonnet 4' },
            { id: 'claude-3-5-haiku-latest', label: 'Claude 3.5 Haiku' },
        ],
    },
    {
        id: 'openrouter',
        label: 'OpenRouter',
        key_placeholder: 'sk-or-...',
        models_endpoint: 'https://openrouter.ai/api/v1/models',
        fallback_models: [
            { id: 'openai/gpt-4o-mini', label: 'OpenAI: GPT-4o mini' },
            { id: 'anthropic/claude-sonnet-4', label: 'Anthropic: Claude Sonnet 4' },
        ],
    },
    {
        id: 'groq',
        label: 'Groq',
        key_placeholder: 'gsk_...',
        models_endpoint: 'https://api.groq.com/openai/v1/models',
        fallback_models: [
            { id: 'llama-3.3-70b-versatile', label: 'Llama 3.3 70B Versatile' },
            { id: 'llama-3.1-8b-instant', label: 'Llama 3.1 8B Instant' },
        ],
    },
];

export const emptyBrand: BrandProfile = {
    profile: '', companies: '', products: '', positioning: '', tone: '', avoid: '', approved_facts: '',
    share_with_ai: false, revision: 0, updated_at: null,
};

export const emptyProvider: ProviderSettings = {
    enabled: false, revision: 0, has_key: false, model: null, provider: 'openai',
    providers: defaultProviders, fallback_models: defaultProviders[0].fallback_models,
    monthly_request_limit: 0, monthly_budget_cents: 0, per_request_cents: 0,
    server_allows_live: false, source: 'none',
    usage: { month: '', attempts: 0, reserved_cents: 0, remaining_attempts: 0, remaining_cents: 0 },
};
