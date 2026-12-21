<?php

namespace App\Console\Commands;

use App\Modules\Publishing\PublicationDispatcher;
use Illuminate\Console\Command;

final class DispatchPublications extends Command
{
    protected $signature = 'mas:dispatch-publications';

    protected $description = 'Dispatch due scheduled/retry publications, enforce missed-window and kill-switch policies, and fence expired claims.';

    public function handle(PublicationDispatcher $dispatcher): int
    {
        $counts = $dispatcher->dispatchDue();
        $this->info(sprintf(
            'Queued: %d; Missed: %d; Paused: %d; Expired claims stopped: %d.',
            $counts['queued'],
            $counts['missed'],
            $counts['paused'],
            $counts['expired_uncertain'],
        ));

        return self::SUCCESS;
    }
}
