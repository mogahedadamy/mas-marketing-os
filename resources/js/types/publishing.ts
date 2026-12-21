export type CapabilityStatus = 'supported' | 'needs_permission' | 'manual_only' | 'blocked';

export interface LinkedInCapabilityItem {
    key: string;
    label: string;
    status: CapabilityStatus;
    required_scopes: string[];
    note: string;
    doc_url: string;
}

export interface LinkedInCapabilitiesMatrix {
    reviewed_at: string;
    api_version: string;
    granted_scopes: string[];
    items: LinkedInCapabilityItem[];
}

export interface SafetyStatus {
    paused: boolean;
    reason: string | null;
    paused_at: string | null;
    resumed_at: string | null;
    timezone: string;
    scope: string;
}

export interface DraftVersionItem {
    revision: number;
    content_hash_prefix: string;
    execution_mode: string;
    scheduled_for: string | null;
    change_note: string | null;
    created_at: string | null;
}

export interface PublicationRecord {
    id: number;
    draft_id: number;
    revision: number;
    platform: string;
    destination_account_key: string;
    destination_account_label: string;
    execution_mode: 'mock' | 'linkedin_api';
    status: string;
    scheduled_for: string | null;
    schedule_timezone: string;
    next_retry_at: string | null;
    attempt_count: number;
    max_attempts: number;
    external_post_id: string | null;
    external_post_url: string | null;
    http_status: number | null;
    failure_code: string | null;
    error_message: string | null;
    completed_at: string | null;
    cancelled_at: string | null;
    created_at: string | null;
}

export interface AnalyticsSnapshot {
    id: number;
    publication_id: number;
    platform: string;
    external_post_id: string;
    source: 'linkedin_api' | 'manual_entry' | 'test_fixture';
    permission_state: string;
    impressions: number | null;
    members_reached: number | null;
    reactions: number | null;
    comments: number | null;
    reshares: number | null;
    saves: number | null;
    fetched_at: string | null;
}

export interface AnalyticsSummary {
    permission: {
        status: CapabilityStatus;
        allowed: boolean;
        reason: string;
    };
    has_real_metrics: boolean;
    snapshots: AnalyticsSnapshot[];
}

export interface AuditLogEntry {
    id: number;
    event: string;
    subject_type: string | null;
    subject_id: number | null;
    outcome: string;
    summary: string;
    context: Record<string, unknown>;
    created_at: string | null;
}

export interface SystemReadinessCheck {
    key: string;
    label: string;
    ok: boolean;
    detail: string;
}

export interface SystemReadinessReport {
    ok: boolean;
    hosting_mode: 'active_worker' | 'limited_manual';
    hosting_mode_label: string;
    db_driver: string;
    scheduler_active: boolean;
    scheduler_last_tick: string | null;
    queued_jobs: number;
    failed_jobs: number;
    pending_schedules: number;
    kill_switch_paused: boolean;
    checks: SystemReadinessCheck[];
    pilot_checklist?: import('./expansion').PilotChecklistItem[];
}

export const defaultSafetyStatus: SafetyStatus = {
    paused: false,
    reason: null,
    paused_at: null,
    resumed_at: null,
    timezone: 'UTC',
    scope: '',
};
