<?php

namespace App\Console\Commands;

use App\Modules\Orchestration\RecoverPendingWork;
use Illuminate\Console\Command;

final class RecoverPending extends Command
{
    protected $signature = 'mas:recover-pending {--age=5 : Minimum age of queued records in minutes}';

    protected $description = 'Recover queued jobs; mark uncertain AI calls failed without replay.';

    public function handle(RecoverPendingWork $recovery): int
    {
        $age = filter_var($this->option('age'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 1440],
        ]);
        if ($age === false) {
            $this->error('Age must be between 1 and 1440 minutes.');

            return self::FAILURE;
        }

        $counts = $recovery->recover(now()->subMinutes($age));
        $this->info("Re-dispatched pipelines: {$counts['pipelines']}; mock publications: {$counts['publications']}; uncertain AI stopped: {$counts['uncertain_ai']}.");

        return self::SUCCESS;
    }
}
