<?php

namespace App\Modules\Orchestration;

use App\Jobs\ProcessPipeline;
use App\Models\Conversation;
use App\Models\PipelineRun;
use App\Modules\AI\AiConfiguration;
use App\Modules\AI\AiStage;
use App\Modules\Skills\SkillDefinition;
use App\Modules\Skills\SkillsCatalog;
use Illuminate\Support\Facades\DB;

final class SubmitWork
{
    public function __construct(
        private readonly SkillsCatalog $skills,
        private readonly AiConfiguration $configuration,
    ) {}

    public function submit(Conversation $conversation, string $content, array $expected = []): PipelineRun
    {
        $selection = $this->configuration->capture($expected);

        return DB::transaction(function () use ($conversation, $content, $selection): PipelineRun {
            $message = $conversation->messages()->create([
                'role' => 'owner',
                'content' => $content,
            ]);

            $run = $conversation->pipelineRuns()->create([
                'message_id' => $message->id,
                'status' => 'queued',
                ...$selection,
            ]);

            $run->tasks()->createMany(array_map(
                fn (SkillDefinition $skill): array => [
                    'department' => $skill->department,
                    'skill_key' => $skill->key,
                    'skill_version' => $skill->version,
                    'status' => 'queued',
                    'summary' => $skill->initialSummary,
                ],
                $this->skills->current($selection['ai_mode']),
            ));

            $conversation->touch();
            ProcessPipeline::dispatch($run->id, $run->ai_mode === 'ai' ? AiStage::Plan->value : null)->afterCommit();

            return $run;
        });
    }
}
