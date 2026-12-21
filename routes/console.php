<?php

use Illuminate\Support\Facades\Schedule;

// Runs due scheduled/retry publications safely with overlap locking (VPS systemd/cron or compatible shared hosting cron).
Schedule::command('mas:dispatch-publications')->everyMinute()->withoutOverlapping(5);
