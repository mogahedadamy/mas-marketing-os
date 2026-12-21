<?php

namespace App\Console\Commands;

use App\Modules\Operations\WorkspaceBackup;
use Illuminate\Console\Command;
use Throwable;

final class RestoreCommand extends Command
{
    protected $signature = 'mas:restore {path : Path to backup JSON file} {--force : Confirm replacing current workspace data}';

    protected $description = 'Restore a checksum-verified workspace backup atomically while enforcing single-owner policy.';

    public function handle(WorkspaceBackup $backup): int
    {
        if (! $this->option('force')) {
            $this->error('Pass --force to confirm restoring and replacing workspace rows.');

            return self::FAILURE;
        }

        try {
            $result = $backup->restoreFromFile((string) $this->argument('path'));
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $total = array_sum($result['counts']);
        $this->info("Restore completed ({$total} rows restored, sha256: {$result['checksum']}).");

        return self::SUCCESS;
    }
}
