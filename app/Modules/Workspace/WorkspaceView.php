<?php

namespace App\Modules\Workspace;

use App\Models\Conversation;
use App\Models\Draft;
use App\Models\Message;
use App\Models\PipelineRun;
use App\Modules\AI\AiConfiguration;
use App\Models\Task;
use App\Models\User;

final class WorkspaceView
{
    public function __construct(private readonly AiConfiguration $configuration) {}

    public function dashboard(User $owner, ?int $conversationId): array
    {
        $conversations = $owner->conversations()
            ->latest('updated_at')->latest('id')->limit(50)->get(['id', 'title']);

        $active = $conversationId === null
            ? $owner->conversations()->latest('updated_at')->latest('id')->first()
            : $owner->conversations()->findOrFail($conversationId);

        return [
            'conversations' => $conversations->toArray(),
            'activeConversation' => $active ? $this->conversation($active) : null,
            'mode' => $this->configuration->mode(),
            'ai' => $this->configuration->publicStatus(),
        ];
    }

    private function conversation(Conversation $conversation): array
    {
        $messages = $conversation->messages()->latest('id')->limit(100)->get();
        $tasks = $conversation->tasks()->with('run')->latest('tasks.id')->limit(100)->get();
        $drafts = $conversation->drafts()->with('run')->latest('drafts.id')->limit(30)->get();

        return [
            'id' => $conversation->id,
            'title' => $conversation->title,
            'messages' => $messages->reverse()->values()->map(fn (Message $message) => [
                'id' => $message->id,
                'role' => $message->role,
                'content' => $message->content,
                'created_at' => $message->created_at->toISOString(),
            ])->all(),
            'tasks' => $tasks->reverse()->values()->map(fn (Task $task) => [
                'id' => $task->id,
                'department' => $task->department,
                'skill_key' => $task->skill_key,
                'skill_version' => $task->skill_version,
                'status' => $task->status,
                'summary' => $task->summary,
                'run_id' => $task->pipeline_run_id,
                'run_status' => $task->run->status,
                'run_error' => $task->run->error,
                'result' => $task->output['plan'] ?? $task->output['feedback'] ?? null,
                ...$this->provenance($task->run),
            ])->all(),
            'drafts' => $drafts->map(fn (Draft $draft) => [
                'id' => $draft->id,
                'content' => $draft->content,
                'run_id' => $draft->pipeline_run_id,
                ...$this->provenance($draft->run),
                'status' => $draft->status,
                'revision' => $draft->revision,
                'created_at' => $draft->created_at->toISOString(),
            ])->all(),
        ];
    }

    private function provenance(PipelineRun $run): array
    {
        return [
            'ai_mode' => $run->ai_mode,
            'ai_provider' => $run->ai_provider,
            'ai_model' => $run->ai_model,
        ];
    }
}
