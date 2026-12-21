<?php

namespace App\Console\Commands;

use App\Modules\Operations\WorkspaceBackup;
use Illuminate\Console\Command;
use Throwable;

final class BackupCommand extends Command
{
    protected $signature = 'mas:backup {--output= : Target JSON backup file path}';

    protected $description = 'Export a portable, checksum-verified workspace backup (encrypted fields stay ciphertext).';

    public function handle(WorkspaceBackup $backup): int
    {
        $target = (string) ($this->option('output') ?: storage_path('app/backups/mas-backup-'.now()->utc()->format('Ymd-His').'.json'));

        try {
            $result = $backup->exportToFile($target);
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $total = array_sum($result['counts']);
        $this->info("Backup written to {$result['path']} ({$total} rows, sha256: {$result['checksum']}).");
        $this->warn('Store APP_KEY securely in a separate location; without APP_KEY encrypted settings cannot be decrypted.');

        return self::SUCCESS;
    }
}
