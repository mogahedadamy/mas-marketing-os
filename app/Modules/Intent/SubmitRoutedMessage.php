<?php

namespace App\Modules\Intent;

use App\Models\Conversation;
use App\Modules\Orchestration\SubmitWork;
use Illuminate\Support\Facades\DB;

final class SubmitRoutedMessage
{
    public function __construct(
        private readonly IntentRouter $router,
        private readonly SubmitWork $work,
        private readonly LocalCoordinator $coordinator,
    ) {}

    public function submit(Conversation $conversation, array $input): void
    {
        $requested = MessageIntent::from($input['intent'] ?? 'auto');
        $resolved = $this->router->resolve($input['content'], $requested);

        if ($resolved === MessageIntent::Content) {
            // Preserve the existing approval-gated content workflow and its
            // AI configuration/consent validation; no new gateway call here.
            $this->work->submit($conversation, $input['content'], $input);

            return;
        }

        DB::transaction(function () use ($conversation, $input, $resolved): void {
            $metadata = ['intent' => $resolved->value, 'source' => 'local'];
            $conversation->messages()->create(['role' => 'owner', 'content' => $input['content'], ...$metadata]);
            $conversation->messages()->create(['role' => 'cmo', 'content' => $this->coordinator->reply($resolved, $conversation), ...$metadata]);
            $conversation->touch();
        });
    }
}
