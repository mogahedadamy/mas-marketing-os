<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Modules\Operations\SystemReadiness;
use Illuminate\Console\Command;

final class PilotCheckCommand extends Command
{
    protected $signature = 'mas:pilot-check {--json : Print checklist as JSON}';

    protected $description = 'Inspect live pilot readiness for AI provider and LinkedIn official integration (no secrets printed).';

    public function handle(SystemReadiness $readiness): int
    {
        $owner = User::query()->orderBy('id')->first();
        $checklist = $readiness->pilotChecklist($owner?->id);

        if ($this->option('json')) {
            $this->line(json_encode([
                'owner_present' => $owner !== null,
                'checklist' => $checklist,
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        $this->info('MAS Marketing OS — Live Pilot Readiness Checklist');
        foreach ($checklist as $item) {
            $status = $item['ready'] ? '[READY]' : '[PENDING]';
            $this->line("{$status} {$item['label']} — {$item['detail']}");
        }

        return self::SUCCESS;
    }
}
