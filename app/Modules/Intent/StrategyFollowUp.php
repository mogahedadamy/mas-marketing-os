<?php

namespace App\Modules\Intent;

use App\Models\Conversation;

final class StrategyFollowUp
{
    public function __construct(private readonly IntentRules $rules) {}

    public function matches(string $message): bool
    {
        $text = $this->rules->normalize($message);

        return preg_match('/^(?:عدل (?:الخطة|الحملة)|خصصها|خليها|غير الجمهور|وسع الخطة|واصل الخطة|اختصر الخطة|adapt it|revise (?:the )?plan|change the audience|continue the plan)(?:\s|[،:,.!?؟]|$)/u', $text) === 1;
    }

    /** Reconstruct at most four refinements, anchored to a real strategy request. */
    public function brief(Conversation $conversation, string $message): ?string
    {
        if (! $this->matches($message)) {
            return $message;
        }

        $previous = $conversation->messages()->where('role', 'owner')
            ->where('source', 'local')->where('intent', 'strategy')
            ->latest('id')->limit(30)->pluck('content');
        $changes = [$message];
        foreach ($previous as $line) {
            if (! $this->matches($line)) {
                return mb_substr($line, 0, 1200)."\n".implode("\n", array_reverse($changes));
            }
            if (count($changes) < 4) {
                $changes[] = mb_substr($line, 0, 400);
            }
        }

        return null;
    }
}
