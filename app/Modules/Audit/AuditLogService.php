<?php

namespace App\Modules\Audit;

use App\Models\AuditLog;

final class AuditLogService
{
    private const BLOCKED_KEY_PATTERN = '/(token|secret|password|api[_-]?key|authorization|cookie|oauth|code|credential)/i';

    private const SECRET_VALUE_PATTERN = '/(sk-[A-Za-z0-9_-]{8,}|Bearer\s+\S+|eyJ[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,})/i';

    public function record(
        int $ownerId,
        string $event,
        string $outcome,
        string $summary,
        ?string $subjectType = null,
        ?int $subjectId = null,
        array $context = [],
    ): AuditLog {
        return AuditLog::query()->create([
            'user_id' => $ownerId,
            'event' => mb_substr($event, 0, 64),
            'subject_type' => $subjectType !== null ? mb_substr($subjectType, 0, 40) : null,
            'subject_id' => $subjectId,
            'outcome' => mb_substr($outcome, 0, 32),
            'summary' => $this->sanitizeString($summary, 255),
            'context' => $this->sanitizeContext($context),
            'created_at' => now(),
        ]);
    }

    public function recent(int $ownerId, int $limit = 30): array
    {
        return AuditLog::query()
            ->where('user_id', $ownerId)
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(fn (AuditLog $log): array => [
                'id' => $log->id,
                'event' => $log->event,
                'subject_type' => $log->subject_type,
                'subject_id' => $log->subject_id,
                'outcome' => $log->outcome,
                'summary' => $log->summary,
                'context' => $log->context ?? [],
                'created_at' => $log->created_at?->utc()->toISOString(),
            ])
            ->all();
    }

    private function sanitizeContext(array $context): ?array
    {
        $clean = [];
        foreach ($context as $key => $value) {
            if (! is_string($key) || preg_match(self::BLOCKED_KEY_PATTERN, $key) === 1) {
                continue;
            }
            if (is_bool($value) || is_int($value) || is_float($value) || $value === null) {
                $clean[$key] = $value;
            } elseif (is_string($value)) {
                $clean[$key] = $this->sanitizeString($value, 200);
            }
        }

        return $clean === [] ? null : $clean;
    }

    private function sanitizeString(string $value, int $maxLength): string
    {
        $clean = preg_replace('/[\p{Cc}\p{Cf}]+/u', ' ', trim($value)) ?? '';
        if (preg_match(self::SECRET_VALUE_PATTERN, $clean) === 1) {
            $clean = preg_replace(self::SECRET_VALUE_PATTERN, '[REDACTED]', $clean) ?? '[REDACTED]';
        }

        return mb_substr($clean, 0, $maxLength);
    }
}
