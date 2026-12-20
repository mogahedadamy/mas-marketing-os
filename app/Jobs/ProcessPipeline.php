<?php

namespace App\Jobs;

use App\Modules\Orchestration\RunPipeline;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

final class ProcessPipeline implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public int $timeout = 30;

    public function __construct(public readonly int $runId) {}

    public function backoff(): array
    {
        return [5, 15, 30];
    }

    public function handle(RunPipeline $pipeline): void
    {
        $pipeline->execute($this->runId);
    }

    public function failed(?Throwable $exception): void
    {
        app(RunPipeline::class)->fail($this->runId);
    }
}
