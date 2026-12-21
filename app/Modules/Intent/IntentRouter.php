<?php

namespace App\Modules\Intent;

final class IntentRouter
{
    public function __construct(private readonly IntentRules $rules, private readonly StrategyFollowUp $followUp) {}

    public function resolve(string $message, MessageIntent $requested = MessageIntent::Auto): MessageIntent
    {
        $text = $this->rules->normalize($message);

        // An override may select a supported workflow, never an external
        // action or content that the owner has explicitly declined.
        if ($this->rules->externalAction($text)) {
            return MessageIntent::Unsupported;
        }
        if ($this->rules->negatesContent($text)) {
            return MessageIntent::Clarify;
        }
        if ($requested === MessageIntent::Auto && $this->followUp->matches($message)) {
            return MessageIntent::Strategy;
        }
        $local = $this->rules->localIntents($text);
        // Explicit non-content choices may resolve local ambiguity. Content
        // may not silently send a request mixing content with local commands.
        if ($requested !== MessageIntent::Auto && $requested !== MessageIntent::Content) {
            return $requested;
        }
        if (count($local) > 1 || ($local !== [] && $this->rules->contentRequest($text))) {
            return MessageIntent::Clarify;
        }
        if ($requested === MessageIntent::Content) {
            return MessageIntent::Content;
        }
        if (count($local) === 1) {
            return $local[0];
        }

        if ($this->rules->informational($text)) {
            return $this->rules->contentRequest($text) ? MessageIntent::Clarify : MessageIntent::Advice;
        }

        return $this->rules->contentRequest($text) ? MessageIntent::Content : MessageIntent::Clarify;
    }
}
