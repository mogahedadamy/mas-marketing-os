<?php

namespace App\Modules\Skills;

final readonly class SkillDefinition
{
    /**
     * @param list<string> $allowedMockActions
     */
    public function __construct(
        public string $key,
        public string $version,
        public string $department,
        public string $instructions,
        public array $allowedMockActions,
        public string $initialSummary,
    ) {}
}
