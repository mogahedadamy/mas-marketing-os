<?php

namespace App\Jobs;

use App\Modules\Publishing\MockPublicationWorker;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

final class PublishMock implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public int $timeout = 30;

    public function __construct(public readonly int $publicationId) {}

    public function backoff(): array
    {
        return [5, 15, 30];
    }

    public function handle(MockPublicationWorker $worker): void
    {
        $worker->execute($this->publicationId);
    }

    public function failed(?Throwable $exception): void
    {
        app(MockPublicationWorker::class)->fail($this->publicationId);
    }
}
