<?php

namespace App\Modules\BrandMemory;

use Closure;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class BrandFields
{
    public const LIMITS = [
        'profile' => 300,
        'companies' => 300,
        'products' => 300,
        'positioning' => 300,
        'tone' => 150,
        'avoid' => 150,
        'approved_facts' => 300,
    ];

    public function validate(#[\SensitiveParameter] array $input): array
    {
        $rules = [
            'revision' => ['required', 'integer', 'min:0', 'max:2147483647'],
            'share_with_ai' => ['required', 'boolean'],
        ];
        foreach (self::LIMITS as $field => $limit) {
            $rules[$field] = ['bail', 'nullable', 'string', 'max:'.$limit, $this->safeText(...)];
        }

        $validated = Validator::make($input, $rules)->validate();
        $profile = $this->normalize($validated);

        // Leave room for the original request, saved plan and draft in the
        // gateway's bounded prompt, including nested JSON escaping.
        if (strlen(json_encode($this->prompt($profile), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) > 4000) {
            throw ValidationException::withMessages(['profile' => 'ذاكرة العلامة طويلة جداً عند جمع الحقول. اختصر النص ثم احفظه.']);
        }

        return [
            'profile_data' => $profile,
            'revision' => (int) $validated['revision'],
            'share_with_ai' => (bool) $validated['share_with_ai'],
        ];
    }

    /** Canonical field order, no owner-supplied extra keys. */
    public function normalize(array $profile): array
    {
        $normalized = [];
        foreach (self::LIMITS as $field => $limit) {
            $normalized[$field] = is_string($profile[$field] ?? null) ? trim($profile[$field]) : '';
        }

        return $normalized;
    }

    /** Data only, never inserted into system/skill instructions. */
    public function prompt(array $profile): string
    {
        return json_encode($this->normalize($profile), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    public function hasContent(array $profile): bool
    {
        return count(array_filter($this->normalize($profile), fn (string $value) => $value !== '')) > 0;
    }

    private function safeText(string $attribute, #[\SensitiveParameter] mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }
        if (! mb_check_encoding($value, 'UTF-8') || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', $value)
            || preg_match('/\b(?:sk-[a-z0-9_-]{12,}|gh[pousr]_[a-z0-9]{12,}|github_pat_[a-z0-9_]{12,}|xox[baprs]-[a-z0-9-]{12,}|AIza[a-z0-9_-]{20,})|-----BEGIN [A-Z ]*PRIVATE KEY-----|\bBearer\s+[a-z0-9._~+\/-]{12,}|\b(?:password|api[_ -]?key|secret|access[_ -]?token)\s*[:=]\s*\S{8,}/i', $value)) {
            $fail('تحتوي ذاكرة العلامة على بيانات غير صالحة أو تشبه أسرار الوصول؛ احذفها قبل الحفظ.');
        }
    }
}
