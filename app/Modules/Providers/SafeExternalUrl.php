<?php

namespace App\Modules\Providers;

use Illuminate\Validation\ValidationException;

/** Validates external HTTPS API base URLs and blocks loopback/private/IP SSRF targets. */
final class SafeExternalUrl
{
    public static function validateHttpsBaseUrl(string $url): string
    {
        $trimmed = rtrim(trim($url), '/');
        if ($trimmed === '' || strlen($trimmed) > 255) {
            throw ValidationException::withMessages(['base_url' => 'أدخل رابط HTTPS صالح للمزوّد المخصص (مثل https://api.tokenrouter.com/v1).']);
        }

        $parts = parse_url($trimmed);
        if (! is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
            throw ValidationException::withMessages(['base_url' => 'يجب أن يبدأ رابط المزوّد المخصص بـ https:// فقط.']);
        }
        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw ValidationException::withMessages(['base_url' => 'لا يُسمح ببيانات دخول أو معلمات استعلام داخل رابط المزوّد.']);
        }

        $host = strtolower(trim((string) ($parts['host'] ?? '')));
        if ($host === '' || ! str_contains($host, '.')) {
            throw ValidationException::withMessages(['base_url' => 'اسم النطاق في رابط المزوّد غير صالح.']);
        }
        if ($host === 'localhost'
            || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.internal')
            || filter_var($host, FILTER_VALIDATE_IP) !== false) {
            throw ValidationException::withMessages(['base_url' => 'يُمنع استخدام عناوين محلية أو عناوين IP مباشرة لحماية الخادم.']);
        }

        return $trimmed;
    }
}
