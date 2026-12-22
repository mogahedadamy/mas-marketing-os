<?php

namespace App\Modules\Approval;

use App\Models\Draft;

final class ApprovalFingerprint
{
    public function calculate(Draft $draft, int $ownerId): string
    {
        return hash('sha256', json_encode([
            'draft_id' => $draft->id,
            'owner_id' => $ownerId,
            'revision' => $draft->revision,
            'content' => $draft->content,
            ...($draft->execution_mode === 'linkedin_api' ? [
                'wire' => \App\Modules\LinkedIn\LinkedInPublisher::commentary($draft->content),
                'connection' => hash('sha256', (string) \Illuminate\Support\Facades\DB::table('linkedin_connections')
                    ->where('user_id', $ownerId)->value('identity')),
            ] : []),
            ...($draft->attachments ? ['media' => array_column($draft->attachments, 'digest')] : []),
            'platform' => $draft->destination_platform ?: 'linkedin',
            'destination' => $draft->destination_account_key ?: 'mock:linkedin',
            'execution_mode' => $draft->execution_mode ?: 'mock',
            'scheduled_for' => $draft->scheduled_for?->utc()->toISOString(),
            'schedule_timezone' => $draft->schedule_timezone ?: 'UTC',
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    public function legacyMockHash(Draft $draft, int $ownerId): string
    {
        return hash('sha256', json_encode([
            'draft_id' => $draft->id,
            'owner_id' => $ownerId,
            'revision' => $draft->revision,
            'content' => $draft->content,
            'destination' => 'mock:linkedin',
            'operation' => 'mock-publish',
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    public function isValid(Draft $draft, int $ownerId): bool
    {
        if ((int) $draft->approved_by !== $ownerId
            || $draft->approved_at === null
            || $draft->approved_revision !== $draft->revision
            || ! is_string($draft->approval_hash)) {
            return false;
        }

        if (hash_equals($this->calculate($draft, $ownerId), $draft->approval_hash)) {
            return true;
        }

        // Preserve upgraded pre-LI-02 mock-only approvals without ever authorizing external execution.
        return ($draft->execution_mode ?: 'mock') === 'mock'
            && ($draft->destination_account_key ?: 'mock:linkedin') === 'mock:linkedin'
            && ! $draft->attachments && $draft->scheduled_for === null
            && hash_equals($this->legacyMockHash($draft, $ownerId), $draft->approval_hash);
    }
}
