<?php

namespace App\Modules\Platforms;

final class InstagramPlatformAdapter implements PlatformContract
{
    public function id(): string
    {
        return 'instagram';
    }

    public function label(): string
    {
        return 'Instagram';
    }

    public function maxCharacters(): int
    {
        return 2200;
    }

    public function officialApiSummary(): string
    {
        return 'Meta Graph API (Instagram Business/Creator + Media Container)';
    }

    public function complianceNote(): string
    {
        return 'النشر عبر API يتطلب حساب Business/Creator ووسائط بصرية معتمدة. الوضع الحالي: تجهيز النص والموجز البصري والنسخ اليدوي.';
    }

    public function capabilities(int $ownerId): array
    {
        return [
            'status' => 'manual_only',
            'items' => [
                ['key' => 'publish_text', 'label' => 'نشر منشور بصري رسمي', 'status' => 'needs_permission', 'required_scopes' => ['instagram_content_publish'], 'note' => 'يتطلب مراجعة تطبيق Meta ووسائط بصرية.'],
                ['key' => 'manual_copy', 'label' => 'نسخ الكابشن والموجز البصري يدويًا', 'status' => 'supported', 'required_scopes' => [], 'note' => 'متاح دائمًا بحد 2200 حرف.'],
            ],
        ];
    }
}
