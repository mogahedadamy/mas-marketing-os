<?php

namespace App\Modules\AI;

use JsonException;

final class StageOutput
{
    public function decode(AiStage $stage, string $text): array
    {
        if (strlen($text) > 50000) {
            throw new AiFailure(AiFailure::INVALID);
        }
        try {
            // Validate the original text, not the SDK's lenient JSON repair.
            $decoded = json_decode($text, true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new AiFailure(AiFailure::INVALID);
        }

        return $this->validate($stage, $decoded);
    }

    public function validate(AiStage $stage, mixed $output): array
    {
        $field = $stage->field();
        $expectedCount = $stage === AiStage::Review ? 2 : 1;
        if (! is_array($output) || count($output) !== $expectedCount || ! is_string($output[$field] ?? null)) {
            throw new AiFailure(AiFailure::INVALID);
        }
        $text = trim($output[$field]);
        if ($text === '' || ! mb_check_encoding($text, 'UTF-8') || mb_strlen($text) > $stage->maxChars()
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', $text)) {
            throw new AiFailure(AiFailure::INVALID);
        }
        if ($stage === AiStage::Review) {
            if (! is_bool($output['suitable_for_owner_review'] ?? null)) {
                throw new AiFailure(AiFailure::INVALID);
            }

            return [$field => $text, 'suitable_for_owner_review' => $output['suitable_for_owner_review']];
        }

        return [$field => $text];
    }
}
