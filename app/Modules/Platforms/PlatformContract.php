<?php

namespace App\Modules\Platforms;

/** Official API adapter contract (zero scraping, zero unofficial automation). */
interface PlatformContract
{
    public function id(): string;

    public function label(): string;

    public function maxCharacters(): int;

    public function officialApiSummary(): string;

    public function complianceNote(): string;

    /** @return array<string, mixed> */
    public function capabilities(int $ownerId): array;
}
