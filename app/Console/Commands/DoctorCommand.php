<?php

namespace App\Console\Commands;

use App\Modules\Operations\SystemReadiness;
use Illuminate\Console\Command;

final class DoctorCommand extends Command
{
    protected $signature = 'mas:doctor';

    protected $description = 'Inspect PHP, extensions, APP_KEY, storage, database, and worker/scheduler readiness.';

    public function handle(SystemReadiness $readiness): int
    {
        $report = $readiness->inspect();
        foreach ($report['checks'] as $check) {
            $badge = $check['ok'] ? 'OK' : 'FAIL';
            $this->line("[{$badge}] {$check['key']}: {$check['detail']}");
        }
        $this->line("Hosting mode: {$report['hosting_mode']} (queued jobs: {$report['queued_jobs']}, failed: {$report['failed_jobs']}, scheduled: {$report['pending_schedules']})");

        return $report['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
