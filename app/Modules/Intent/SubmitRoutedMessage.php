<?php

namespace App\Modules\Intent;

use App\Models\Conversation;
use App\Modules\Campaign\CampaignPlanner;
use App\Modules\Memory\ConversationMemory;
use App\Modules\Orchestration\SubmitWork;
use Illuminate\Support\Facades\DB;

final class SubmitRoutedMessage
{
    public function __construct(
        private readonly IntentRouter $router,
        private readonly SubmitWork $work,
        private readonly LocalCoordinator $coordinator,
        private readonly ConversationMemory $memory,
        private readonly StrategyFollowUp $followUp,
        private readonly CampaignPlanner $planner,
    ) {}

    public function submit(Conversation $conversation, array $input): void
    {
        DB::transaction(function () use ($conversation, $input): void {
            $text = $input['content'];
            $confirmation = $this->memory->handle($conversation, $text);
            if ($confirmation !== null) {
                $this->record($conversation, 'memory', 'إدارة ذاكرة المحادثة', $confirmation);

                return;
            }

            $choice = MessageIntent::from($input['intent'] ?? 'auto');
            $intent = $this->router->resolve($text, $choice);
            if ($intent === MessageIntent::Content || $intent === MessageIntent::Dialogue) {
                $this->work->submit($conversation, $text, $input);

                return;
            }
            if ($intent === MessageIntent::Strategy) {
                $this->strategy($conversation, $text);

                return;
            }
            $this->record($conversation, $intent->value, $text, $this->coordinator->reply($intent, $conversation));
        }, 3);
    }

    private function strategy(Conversation $conversation, string $text): void
    {
        $conversation->newQuery()->whereKey($conversation->id)->lockForUpdate()->firstOrFail();
        $brief = $this->followUp->brief($conversation, $text);
        if ($brief === null) {
            $this->record($conversation, 'clarify', $text, 'لم أجد خطة سابقة هنا. اكتب هدف الحملة والجمهور أو افتح محادثة الخطة.');

            return;
        }

        $message = $conversation->messages()->create([
            'role' => 'owner', 'content' => $text, 'intent' => 'strategy', 'source' => 'local',
        ]);
        $reply = $this->planner->plan($conversation, $message, ($this->memory->read($conversation) ?? '')."\n".$brief);
        $this->record($conversation, 'strategy', null, $reply);
    }

    private function record(Conversation $conversation, string $intent, ?string $text, string $reply): void
    {
        $metadata = ['intent' => $intent, 'source' => 'local'];
        if ($text !== null) {
            $conversation->messages()->create(['role' => 'owner', 'content' => $text, ...$metadata]);
        }
        $conversation->messages()->create(['role' => 'cmo', 'content' => $reply, ...$metadata]);
        $conversation->touch();
    }
}
