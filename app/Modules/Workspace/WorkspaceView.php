<?php

namespace App\Modules\Workspace;

use App\Models\Conversation;
use App\Modules\Agency\CommunityTriageService;
use App\Modules\Agency\CreativeBriefService;
use App\Modules\Agency\DepartmentCatalog;
use App\Modules\LinkedIn\LinkedInConnection;
use App\Modules\Memory\ConversationMemory;
use App\Models\Draft;
use App\Models\Message;
use App\Models\PipelineRun;
use App\Modules\AI\AiConfiguration;
use App\Modules\Analytics\PostAnalyticsService;
use App\Modules\Audit\AuditLogService;
use App\Modules\BrandMemory\BrandCatalog;
use App\Modules\BrandMemory\BrandMemory;
use App\Modules\Operations\SystemReadiness;
use App\Modules\Platforms\PlatformAccountService;
use App\Modules\Platforms\PlatformRegistry;
use App\Modules\Providers\ProviderConnectionVault;
use App\Modules\Providers\ProviderManagement;
use App\Modules\Providers\RoleModelRouter;
use App\Modules\Publishing\PublicationHistory;
use App\Modules\Safety\GlobalKillSwitch;
use App\Models\DraftVersion;
use App\Models\Task;
use App\Models\User;

final class WorkspaceView
{
    public function __construct(
        private readonly AiConfiguration $configuration,
        private readonly BrandMemory $brand,
        private readonly BrandCatalog $brands,
        private readonly ConversationMemory $memory,
        private readonly ProviderManagement $providers,
        private readonly ProviderConnectionVault $connectionVault,
        private readonly RoleModelRouter $roleRouter,
        private readonly LinkedInConnection $linkedin,
        private readonly PlatformRegistry $platforms,
        private readonly PlatformAccountService $platformAccounts,
        private readonly CommunityTriageService $community,
        private readonly GlobalKillSwitch $killSwitch,
        private readonly AuditLogService $audit,
        private readonly PublicationHistory $publications,
        private readonly PostAnalyticsService $analytics,
        private readonly SystemReadiness $readiness,
    ) {}

    public function dashboard(User $owner, ?int $conversationId): array
    {
        $conversations = $owner->conversations()->with('brand:id,name,slug')
            ->latest('updated_at')->latest('id')->limit(50)->get(['id', 'title', 'brand_id']);

        $active = $conversationId === null
            ? $owner->conversations()->with('brand:id,name,slug')->latest('updated_at')->latest('id')->first()
            : $owner->conversations()->with('brand:id,name,slug')->findOrFail($conversationId);

        return [
            'conversations' => $conversations->map(fn (Conversation $c): array => [
                'id' => $c->id,
                'title' => $c->title,
                'brand_id' => $c->brand_id,
                'brand_name' => $c->brand?->name,
            ])->all(),
            'activeConversation' => $active ? $this->conversation($active) : null,
            'mode' => $this->configuration->mode($owner->id),
            'ai' => $this->configuration->publicStatus($owner->id),
            'brand' => $this->brand->view($owner),
            'brands' => $this->brands->list($owner),
            'platforms' => $this->platforms->overview($owner->id),
            'platformAccounts' => $this->platformAccounts->list($owner->id),
            'departments' => DepartmentCatalog::all(),
            'communityItems' => $this->community->recent($owner->id, 15),
            'providerSettings' => $this->providers->view($owner->id),
            'providerConnections' => $this->connectionVault->list($owner->id),
            'delegationRoles' => RoleModelRouter::roles(),
            'agentRoutes' => $this->roleRouter->list($owner->id),
            'mediaLibrary' => app(\App\Modules\LinkedIn\MediaLibrary::class)->items($owner->id),
            'linkedin' => $this->linkedin->view($owner->id),
            'safety' => $this->killSwitch->view($owner->id),
            'publications' => $this->publications->recent($owner->id, 25),
            'analytics' => $this->analytics->summary($owner->id, 15),
            'auditLogs' => $this->audit->recent($owner->id, 25),
            'systemReadiness' => $this->readiness->inspect($owner->id),
        ];
    }

    private function conversation(Conversation $conversation): array
    {
        $messages = $conversation->messages()->latest('id')->limit(100)->get();
        $tasks = $conversation->tasks()->with('run')->latest('tasks.id')->limit(100)->get();
        $drafts = $conversation->drafts()->with(['run', 'versions', 'creativeBrief'])->latest('drafts.id')->limit(30)->get();

        return [
            'id' => $conversation->id,
            'brand_id' => $conversation->brand_id,
            'brand_name' => $conversation->brand?->name,
            'private_note' => $this->memory->read($conversation),
            'title' => $conversation->title,
            'messages' => $messages->reverse()->values()->map(fn (Message $message) => [
                'id' => $message->id,
                'role' => $message->role,
                'intent' => $message->intent,
                'source' => $message->source,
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
                'caption' => $draft->caption,
                'hashtags' => $draft->hashtags ?? [],
                'attachments' => array_map(fn ($item) => ['id' => $item['id'], 'mime' => $item['mime']], $draft->attachments ?? []),
                'poster_url' => $draft->poster_path ? "/drafts/{$draft->id}/poster?v=".urlencode(basename($draft->poster_path)) : null,
                'poster_dimensions' => $draft->poster_dimensions,
                'poster_design_type' => $draft->poster_design_type,
                'poster_language' => $draft->poster_language,
                'poster_source' => $draft->poster_source,
                'poster_model' => $draft->poster_model,
                'run_id' => $draft->pipeline_run_id,
                ...$this->provenance($draft->run),
                'status' => $draft->status,
                'revision' => $draft->revision,
                'destination_platform' => $draft->destination_platform ?: 'linkedin',
                'destination_account_key' => $draft->destination_account_key ?: 'mock:linkedin',
                'destination_account_label' => $draft->destination_account_label ?: 'LinkedIn · محاكاة محلية',
                'execution_mode' => $draft->execution_mode ?: 'mock',
                'scheduled_for' => $draft->scheduled_for?->utc()->toISOString(),
                'schedule_timezone' => $draft->schedule_timezone ?: 'UTC',
                'approval_hash_prefix' => is_string($draft->approval_hash) ? substr($draft->approval_hash, 0, 12) : null,
                'creative_brief' => $draft->creativeBrief ? CreativeBriefService::formatView($draft->creativeBrief) : null,
                'versions' => $draft->versions->take(5)->map(fn (DraftVersion $v): array => [
                    'revision' => $v->revision,
                    'content_hash_prefix' => substr($v->content_hash, 0, 12),
                    'execution_mode' => $v->execution_mode,
                    'scheduled_for' => $v->scheduled_for?->utc()->toISOString(),
                    'change_note' => $v->change_note,
                    'created_at' => $v->created_at?->utc()->toISOString(),
                ])->values()->all(),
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
