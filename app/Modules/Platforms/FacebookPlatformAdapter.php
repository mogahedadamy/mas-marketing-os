<?php

namespace App\Modules\Platforms;

final class FacebookPlatformAdapter implements PlatformContract
{
    public function id(): string
    {
        return 'facebook';
    }

    public function label(): string
    {
        return 'Facebook Pages';
    }

    public function maxCharacters(): int
    {
        return 5000;
    }

    public function officialApiSummary(): string
    {
        return 'Meta Graph API (Pages Management — pages_manage_posts)';
    }

    public function complianceNote(): string
    {
        return 'يدعم الصفحات التجارية فقط عبر API الرسمي، وليس الحسابات الشخصية. الوضع الحالي: مسودات ونسخ يدوي.';
    }

    public function capabilities(int $ownerId): array
    {
        return [
            'status' => 'manual_only',
            'items' => [
                ['key' => 'publish_text', 'label' => 'نشر على صفحة رسمية', 'status' => 'needs_permission', 'required_scopes' => ['pages_manage_posts'], 'note' => 'يتطلب تطبيق Meta ومراجعة صلاحيات الصفحة.'],
                ['key' => 'manual_copy', 'label' => 'نسخ النص المعتمد يدويًا', 'status' => 'supported', 'required_scopes' => [], 'note' => 'متاح دائمًا بحد 5000 حرف.'],
            ],
        ];
    }
}
