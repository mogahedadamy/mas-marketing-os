<?php

namespace App\Jobs;

use App\Modules\Publishing\PublicationWorker;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

final class ExecutePublication implements ShouldQueue
{
    use Queueable;

    /**
     * Never let Laravel's generic queue retrier blindly replay an uncertain external HTTP call.
     * Bounded retries (e.g., 429 Retry-After) are scheduled explicitly by PublicationWorker.
     */
    public int $tries = 1;

    public int $timeout = 30;

    public function __construct(public readonly int $publicationId) {}

    public function handle(PublicationWorker $worker): void
    {
        $worker->execute($this->publicationId);
    }

    public function failed(?Throwable $exception): void
    {
        app(PublicationWorker::class)->handleJobFailure($this->publicationId);
    }
}
