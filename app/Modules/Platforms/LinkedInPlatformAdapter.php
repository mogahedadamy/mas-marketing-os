<?php

namespace App\Modules\Platforms;

use App\Modules\LinkedIn\LinkedInCapabilities;

final class LinkedInPlatformAdapter implements PlatformContract
{
    public function __construct(private readonly LinkedInCapabilities $capabilities) {}

    public function id(): string
    {
        return 'linkedin';
    }

    public function label(): string
    {
        return 'LinkedIn';
    }

    public function maxCharacters(): int
    {
        return 3000;
    }

    public function officialApiSummary(): string
    {
        return 'LinkedIn REST Posts API (/rest/posts) & OpenID Connect';
    }

    public function complianceNote(): string
    {
        return 'الأولوية الأولى. الهوية (openid/profile) منفصلة عن النشر (w_member_social) والتحليلات (r_member_postAnalytics).';
    }

    public function capabilities(int $ownerId): array
    {
        return $this->capabilities->matrix($ownerId);
    }
}
