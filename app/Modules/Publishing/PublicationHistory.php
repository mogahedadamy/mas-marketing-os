<?php

namespace App\Modules\Publishing;

use App\Models\Publication;

final class PublicationHistory
{
    public function recent(int $ownerId, int $limit = 30): array
    {
        return Publication::query()
            ->where('user_id', $ownerId)
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(fn (Publication $pub): array => [
                'id' => $pub->id,
                'draft_id' => $pub->draft_id,
                'revision' => $pub->revision,
                'platform' => $pub->platform,
                'destination_account_key' => $pub->destination_account_key,
                'destination_account_label' => $pub->destination_account_label,
                'execution_mode' => $pub->execution_mode,
                'status' => $pub->status,
                'scheduled_for' => $pub->scheduled_for?->utc()->toISOString(),
                'schedule_timezone' => $pub->schedule_timezone,
                'next_retry_at' => $pub->next_retry_at?->utc()->toISOString(),
                'attempt_count' => $pub->attempt_count,
                'max_attempts' => $pub->max_attempts,
                'external_post_id' => $pub->external_post_id,
                'external_post_url' => $pub->external_post_url,
                'http_status' => $pub->http_status,
                'failure_code' => $pub->failure_code,
                'error_message' => $pub->error_message,
                'completed_at' => $pub->completed_at?->utc()->toISOString(),
                'cancelled_at' => $pub->cancelled_at?->utc()->toISOString(),
                'created_at' => $pub->created_at?->utc()->toISOString(),
            ])
            ->all();
    }
}
