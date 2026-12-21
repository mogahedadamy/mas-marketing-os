<?php

namespace App\Modules\LinkedIn;

final readonly class LinkedInPublishResult
{
    public const SUCCEEDED = 'succeeded';

    public const RATE_LIMITED = 'rate_limited';

    public const UNCERTAIN = 'uncertain';

    public const FAILED = 'failed';

    public function __construct(
        public string $outcome,
        public ?int $httpStatus,
        public ?string $postId = null,
        public ?string $postUrl = null,
        public ?string $failureCode = null,
        public ?string $safeMessage = null,
        public ?int $retryAfterSeconds = null,
    ) {}
}
