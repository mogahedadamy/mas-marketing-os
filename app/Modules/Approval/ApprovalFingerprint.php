<?php

namespace App\Modules\Approval;

use App\Models\Draft;

final class ApprovalFingerprint
{
    public function calculate(Draft $draft, int $ownerId): string
    {
        // The target is intentionally a synthetic LinkedIn destination,
        // never an external account or provider credential.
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
        return (int) $draft->approved_by === $ownerId
            && $draft->approved_at !== null
            && $draft->approved_revision === $draft->revision
            && is_string($draft->approval_hash)
            && hash_equals($this->calculate($draft, $ownerId), $draft->approval_hash);
    }
}
