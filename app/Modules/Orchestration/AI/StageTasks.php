<?php

namespace App\Modules\Orchestration\AI;

use App\Models\PipelineRun;
use App\Models\Task;
use App\Modules\AI\AiFailure;
use App\Modules\AI\AiStage;
use App\Modules\AI\StageOutput;
use App\Modules\BrandMemory\BrandMemory;
use App\Modules\Skills\SkillDefinition;
use App\Modules\Skills\SkillsCatalog;
use DomainException;

final class StageTasks
{
    public function __construct(
        private readonly SkillsCatalog $skills,
        private readonly StageOutput $output,
        private readonly BrandMemory $brandMemory,
        private readonly DialogueContext $dialogueContext,
    ) {}

    public function task(PipelineRun $run, AiStage $stage): Task
    {
        return $run->tasks()->where('department', $stage->value)->first()
            ?? throw new AiFailure(AiFailure::SKILL);
    }

    public function skill(Task $task, AiStage $stage): SkillDefinition
    {
        try {
            return $this->skills->require($task->skill_key, $task->skill_version, $stage->value, $stage->action());
        } catch (DomainException) {
            throw new AiFailure(AiFailure::SKILL);
        }
    }

    public function next(PipelineRun $run): ?AiStage
    {
        $next = null;
        $stages = $run->getRawOriginal('dialogue_context') === null ? AiStage::contentStages() : [AiStage::Dialogue];
        foreach ($stages as $stage) {
            $task = $this->task($run, $stage);
            $this->skill($task, $stage);
            if ($task->status === 'completed') {
                // Never trust a later completion without preceding checkpoints.
                if ($next !== null) {
                    throw new AiFailure(AiFailure::SKILL);
                }
                $this->output->validate($stage, $task->output);
            } elseif ($task->status === 'queued') {
                $next ??= $stage;
            } else {
                throw new AiFailure(AiFailure::SKILL);
            }
        }
        if ($run->tasks()->count() !== count($stages)) {
            throw new AiFailure(AiFailure::SKILL);
        }

        return $next;
    }

    public function context(PipelineRun $run, AiStage $stage): array
    {
        $brief = $run->message;
        if ($brief === null || $brief->role !== 'owner' || $brief->conversation_id !== $run->conversation_id
            || ! is_string($brief->content) || trim($brief->content) === '' || mb_strlen($brief->content) > 4000) {
            throw new AiFailure(AiFailure::SKILL);
        }
        $context = ['request' => $brief->content];
        if ($brief->source !== 'pipeline' || $brief->intent !== ($stage === AiStage::Dialogue ? 'dialogue' : 'content')) {
            throw new AiFailure(AiFailure::SKILL);
        }
        if ($stage === AiStage::Dialogue) {
            return $context + ['history' => $this->dialogueContext->history($run)];
        }
        $brand = $this->brandMemory->forAi($run);
        if ($brand !== null) {
            $context['brand_memory'] = $brand;
        }
        foreach (AiStage::contentStages() as $prior) {
            if ($prior === $stage) {
                break;
            }
            $task = $this->task($run, $prior);
            $validated = $this->output->validate($prior, $task->output);
            $context[$prior->field()] = $validated[$prior->field()];
        }

        return $context;
    }
}
