<?php

namespace App\Modules\AI;

use Illuminate\Contracts\JsonSchema\JsonSchema;

/** The only supported stages, ordered by the coordinator, not by the model. */
enum AiStage: string
{
    case Plan = 'CMO';
    case Write = 'Writer';
    case Review = 'Reviewer';
    case Dialogue = 'Dialogue';

    /** @return list<self> */
    public static function contentStages(): array
    {
        return [self::Plan, self::Write, self::Review];
    }

    public function action(): string
    {
        return match ($this) {
            self::Dialogue => 'ai.dialogue',
            self::Plan => 'ai.plan',
            self::Write => 'ai.write-draft',
            self::Review => 'ai.review-draft',
        };
    }

    public function field(): string
    {
        return match ($this) {
            self::Dialogue => 'reply',
            self::Plan => 'plan',
            self::Write => 'draft',
            self::Review => 'feedback',
        };
    }

    public function maxChars(): int
    {
        return match ($this) {
            self::Plan, self::Review => 1600,
            self::Dialogue, self::Write => 3000,
        };
    }

    public function schema(JsonSchema $schema): array
    {
        $fields = [$this->field() => $schema->string()->required()];
        if ($this === self::Review) {
            $fields['suitable_for_owner_review'] = $schema->boolean()->required();
        }

        return $fields;
    }

    public function summary(): string
    {
        return match ($this) {
            self::Dialogue => 'وصل رد مدير الوكالة في المحادثة.',
            self::Plan => 'تم إعداد الخطة النصية.',
            self::Write => 'تمت صياغة النص بانتظار المراجعة.',
            self::Review => 'تمت المراجعة الآلية؛ القرار النهائي للمالك.',
        };
    }

    public function next(): ?self
    {
        return match ($this) {
            self::Plan => self::Write,
            self::Write => self::Review,
            self::Dialogue, self::Review => null,
        };
    }
}
