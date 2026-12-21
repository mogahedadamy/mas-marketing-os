<?php

namespace App\Modules\Orchestration;

use App\Jobs\ProcessPipeline;
use App\Models\Conversation;
use App\Models\PipelineRun;
use App\Models\User;
use App\Modules\AI\AiConfiguration;
use App\Modules\AI\AiStage;
use App\Modules\BrandMemory\BrandMemory;
use App\Modules\Orchestration\AI\DialogueContext;
use App\Modules\Safety\GlobalKillSwitch;
use App\Modules\Skills\SkillDefinition;
use App\Modules\Skills\SkillsCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SubmitWork
{
    public function __construct(
        private readonly SkillsCatalog $skills,
        private readonly AiConfiguration $configuration,
        private readonly BrandMemory $brandMemory,
        private readonly DialogueContext $dialogueContext,
        private readonly GlobalKillSwitch $killSwitch,
    ) {}

    public function submit(Conversation $conversation, string $content, array $expected = []): PipelineRun
    {
        return DB::transaction(function () use ($conversation, $content, $expected): PipelineRun {
            User::query()->lockForUpdate()->findOrFail($conversation->user_id);
            $selection = $this->configuration->capture($expected, (int) $conversation->user_id);
            if ($selection['ai_mode'] === 'ai' && $this->killSwitch->isPaused((int) $conversation->user_id)) {
                throw ValidationException::withMessages(['content' => GlobalKillSwitch::PAUSED_MESSAGE]);
            }
            $dialogue = ($expected['intent'] ?? null) === 'dialogue';
            $context = $dialogue ? $this->dialogueContext->capture($conversation, $selection, $expected) : null;
            $snapshot = $dialogue ? null : $this->brandMemory->snapshot(
                (int) $conversation->user_id,
                $selection['ai_mode'],
                isset($expected['expected_brand_revision']) ? (int) $expected['expected_brand_revision'] : null,
                $conversation->brand_id,
            );
            $message = $conversation->messages()->create([
                'role' => 'owner',
                'intent' => $dialogue ? 'dialogue' : 'content',
                'content' => $content,
            ]);

            $run = $conversation->pipelineRuns()->create([
                'message_id' => $message->id,
                'status' => 'queued',
                ...$selection,
                'brand_snapshot' => $snapshot,
                'dialogue_context' => $context,
            ]);

            $run->tasks()->createMany(array_map(
                fn (SkillDefinition $skill): array => [
                    'department' => $skill->department,
                    'skill_key' => $skill->key,
                    'skill_version' => $skill->version,
                    'status' => 'queued',
                    'summary' => $skill->initialSummary,
                ],
                $dialogue ? [$this->skills->dialogue()] : $this->skills->current($selection['ai_mode']),
            ));

            $conversation->touch();
            $first = $dialogue ? AiStage::Dialogue : AiStage::Plan;
            ProcessPipeline::dispatch($run->id, $run->ai_mode === 'ai' ? $first->value : null)->afterCommit();

            return $run;
        });
    }
}
