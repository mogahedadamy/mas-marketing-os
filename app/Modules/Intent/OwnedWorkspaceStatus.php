<?php

namespace App\Modules\Intent;

use App\Models\Draft;
use App\Models\PipelineRun;

final class OwnedWorkspaceStatus
{
    public function reply(int $ownerId): string
    {
        $runs = PipelineRun::query()->whereNull('dialogue_context')->whereHas('conversation', fn ($query) => $query->where('user_id', $ownerId))
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $drafts = Draft::query()->whereHas('run.conversation', fn ($query) => $query->where('user_id', $ownerId))
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return sprintf(
            "هذه حالة مساحة عملك المحلية فقط:\n- مهام المحتوى المنتظرة: %d\n- قيد التنفيذ: %d\n- المكتملة: %d\n- المتعذرة: %d\n- مسودات تنتظر قرارك: %d\n- مسودات معتمدة: %d\n- نشر تجريبي مكتمل: %d\n\nلا توجد إحصاءات وصول أو تفاعل فعلية من LinkedIn في هذا التقرير.",
            $runs->get('queued', 0), $runs->get('running', 0),
            $runs->get('completed', 0), $runs->get('failed', 0),
            $drafts->get('pending', 0), $drafts->get('approved', 0),
            $drafts->get('mock_published', 0),
        );
    }
}
