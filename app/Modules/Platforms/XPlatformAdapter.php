<?php

namespace App\Modules\Platforms;

final class XPlatformAdapter implements PlatformContract
{
    public function id(): string
    {
        return 'x';
    }

    public function label(): string
    {
        return 'X (Twitter)';
    }

    public function maxCharacters(): int
    {
        return 280;
    }

    public function officialApiSummary(): string
    {
        return 'X API v2 (OAuth 2.0 PKCE) — يحتاج اشتراك وموافقة تطبيق رسمي';
    }

    public function complianceNote(): string
    {
        return 'الوضع الحالي: إعداد المسودات والنسخ اليدوي فقط حتى اعتماد مفاتيح X API الرسمية.';
    }

    public function capabilities(int $ownerId): array
    {
        return [
            'status' => 'manual_only',
            'items' => [
                ['key' => 'publish_text', 'label' => 'نشر تغريدة نصية رسمي', 'status' => 'needs_permission', 'required_scopes' => ['tweet.write', 'users.read'], 'note' => 'يحتاج ربط تطبيق X API v2 رسمي.'],
                ['key' => 'manual_copy', 'label' => 'نسخ النص المعتمد يدويًا', 'status' => 'supported', 'required_scopes' => [], 'note' => 'متاح دائمًا مع التحقق من حد 280 حرفًا.'],
            ],
        ];
    }
}
