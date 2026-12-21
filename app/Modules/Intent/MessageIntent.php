<?php

namespace App\Modules\Intent;

enum MessageIntent: string
{
    case Auto = 'auto';
    case Dialogue = 'dialogue';
    case Content = 'content';
    case Strategy = 'strategy';
    case Status = 'status';
    case Advice = 'advice';
    case Clarify = 'clarify';
    case Unsupported = 'unsupported';

    /** Server-resolved outcomes (Clarify, Unsupported) are not client choices. */
    public static function choices(): array
    {
        return array_map(
            fn (self $intent): string => $intent->value,
            [self::Auto, self::Content, self::Dialogue, self::Strategy, self::Status, self::Advice],
        );
    }
}
