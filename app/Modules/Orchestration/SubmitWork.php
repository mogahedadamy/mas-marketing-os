<?php

namespace App\Modules\Orchestration;

use App\Jobs\ProcessPipeline;
use App\Models\Conversation;
use App\Models\PipelineRun;
use App\Modules\Skills\SkillDefinition;
use App\Modules\Skills\SkillsCatalog;
use Illuminate\Support\Facades\DB;

final class SubmitWork
{
    public function __construct(private readonly SkillsCatalog $skills) {}

    public function submit(Conversation $conversation, string $content): PipelineRun
    {
        return DB::transaction(function () use ($conversation, $content): PipelineRun {
            $message = $conversation->messages()->create([
                'role' => 'owner',
                'content' => $content,
            ]);

            $run = $conversation->pipelineRuns()->create([
                'message_id' => $message->id,
                'status' => 'queued',
            ]);

            $run->tasks()->createMany(array_map(
                fn (SkillDefinition $skill): array => [
                    'department' => $skill->department,
                    'skill_key' => $skill->key,
                    'skill_version' => $skill->version,
                    'status' => 'queued',
                    'summary' => $skill->initialSummary,
                ],
                $this->skills->current(),
            ));

            $conversation->touch();
            ProcessPipeline::dispatch($run->id)->afterCommit();

            return $run;
        });
    }
}
