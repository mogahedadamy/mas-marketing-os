<?php

namespace App\Modules\Orchestration\AI;

use App\Models\Conversation;
use App\Models\PipelineRun;
use App\Modules\AI\AiFailure;
use App\Modules\AI\AiStage;
use App\Modules\AI\StageOutput;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Validation\ValidationException;

final class DialogueContext
{
    private const EXCHANGES = 3;
    private const SNIPPET = 600;

    public function __construct(private readonly StageOutput $output) {}

    /** Called under the owner's submission lock. History is frozen before enqueue. */
    public function capture(Conversation $conversation, array $selection, array $expected): array
    {
        if ($selection['ai_mode'] !== 'ai' || ($expected['dialogue_consent'] ?? null) !== true) {
            throw ValidationException::withMessages(['content' => 'يتطلب الحوار مزودًا مفعّلًا وموافقتك على مشاركة الرسالة والسياق لهذا الطلب.']);
        }
        $runs = $conversation->pipelineRuns()->where('ai_mode', 'ai')->whereNotNull('dialogue_context');
        if ((clone $runs)->whereIn('status', ['queued', 'running'])->lockForUpdate()->first()) {
            throw ValidationException::withMessages(['content' => 'انتظر وصول الرد الحالي قبل إرسال رسالة حوار جديدة.']);
        }

        $recent = $runs->where('status', 'completed')->where('ai_settings_version', $selection['ai_settings_version'])
            ->whereHas('message', fn ($query) => $query->where('conversation_id', $conversation->id)
                ->where('role', 'owner')->where('intent', 'dialogue')->where('source', 'pipeline'))
            ->with(['message', 'tasks'])->latest('id')->limit(self::EXCHANGES)->get();
        $history = [];
        foreach ($recent->reverse() as $run) {
            $task = $run->tasks->first();
            if ($run->tasks->count() !== 1 || $task?->department !== AiStage::Dialogue->value
                || $task->status !== 'completed' || $task->skill_key !== 'cmo-dialogue') {
                continue;
            }
            $reply = $this->output->validate(AiStage::Dialogue, $task->output)['reply'];
            $history[] = [
                'owner' => mb_substr($run->message->content, 0, self::SNIPPET),
                'cmo' => mb_substr($reply, 0, self::SNIPPET),
            ];
        }

        return ['conversation_id' => $conversation->id, 'history' => $history];
    }

    public function history(PipelineRun $run): array
    {
        try {
            $snapshot = $run->dialogue_context;
        } catch (DecryptException) {
            throw new AiFailure(AiFailure::CONFIGURATION);
        }
        if (($snapshot['conversation_id'] ?? null) !== $run->conversation_id || ! is_array($snapshot['history'] ?? null)
            || count($snapshot['history']) > self::EXCHANGES || $run->getRawOriginal('brand_snapshot') !== null) {
            throw new AiFailure(AiFailure::SKILL);
        }

        return $snapshot['history'];
    }
}
