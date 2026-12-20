<?php

namespace App\Modules\Workspace;

use App\Models\Conversation;
use App\Models\Draft;
use App\Models\Message;
use App\Models\Task;
use App\Models\User;

final class WorkspaceView
{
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
            'mode' => 'mock',
        ];
    }

    private function conversation(Conversation $conversation): array
    {
        $messages = $conversation->messages()->latest('id')->limit(100)->get();
        $tasks = $conversation->tasks()->latest('tasks.id')->limit(100)->get();
        $drafts = $conversation->drafts()->latest('drafts.id')->limit(30)->get();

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
            ])->all(),
            'drafts' => $drafts->map(fn (Draft $draft) => [
                'id' => $draft->id,
                'content' => $draft->content,
                'status' => $draft->status,
                'revision' => $draft->revision,
                'created_at' => $draft->created_at->toISOString(),
            ])->all(),
        ];
    }
}
