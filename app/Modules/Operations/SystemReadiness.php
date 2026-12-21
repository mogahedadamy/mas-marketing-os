<?php

namespace App\Modules\Operations;

use App\Modules\Safety\GlobalKillSwitch;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

final class SystemReadiness
{
    public const HEARTBEAT_CACHE_KEY = 'mas:scheduler:last_tick';

    private const REQUIRED_EXTENSIONS = [
        'ctype', 'curl', 'dom', 'fileinfo', 'filter', 'hash',
        'mbstring', 'openssl', 'pdo', 'session', 'tokenizer', 'xml',
    ];

    public function __construct(private readonly GlobalKillSwitch $killSwitch) {}

    public function recordSchedulerHeartbeat(): void
    {
        try {
            Cache::put(self::HEARTBEAT_CACHE_KEY, now()->utc()->toISOString(), now()->addHours(24));
        } catch (Throwable) {
            // Never fail a publication dispatch tick if cache storage is transiently unavailable.
        }
    }

    /**
     * Public minimal health payload (unauthenticated /health) — contains zero secrets or versions.
     */
    public function publicHealth(): array
    {
        $dbOk = $this->databaseReachable();

        return [
            'status' => $dbOk ? 'ok' : 'degraded',
            'db' => $dbOk,
        ];
    }

    /**
     * Owner-authenticated operational readiness summary for UI and mas:doctor CLI.
     */
    public function inspect(?int $ownerId = null): array
    {
        $dbOk = $this->databaseReachable();
        $driver = (string) config('database.default');
        $missingExtensions = array_values(array_filter(
            self::REQUIRED_EXTENSIONS,
            fn (string $ext): bool => ! extension_loaded($ext),
        ));
        $dbExt = $driver === 'mysql' ? 'pdo_mysql' : 'pdo_sqlite';
        if (! extension_loaded($dbExt)) {
            $missingExtensions[] = $dbExt;
        }

        $storageWritable = is_writable(storage_path('framework')) && is_writable(storage_path('logs'));
        $appKeySet = filled(config('app.key'));
        $debugSafe = ! config('app.debug') || app()->environment(['local', 'testing']);

        $queuedJobs = $dbOk && Schema::hasTable('jobs') ? (int) DB::table('jobs')->count() : 0;
        $failedJobs = $dbOk && Schema::hasTable('failed_jobs') ? (int) DB::table('failed_jobs')->count() : 0;
        $pendingSchedules = $dbOk && Schema::hasTable('publications')
            ? (int) DB::table('publications')->where('status', 'scheduled')->count()
            : 0;

        $lastTick = $this->lastSchedulerTick();
        $schedulerActive = $lastTick !== null && now()->utc()->diffInMinutes(\Carbon\CarbonImmutable::parse($lastTick)) <= 5;
        $hostingMode = $schedulerActive ? 'active_worker' : 'limited_manual';

        $checks = [
            ['key' => 'php', 'label' => 'إصدار PHP 8.4+', 'ok' => PHP_VERSION_ID >= 80400, 'detail' => PHP_VERSION],
            ['key' => 'extensions', 'label' => 'إضافات PHP المطلوبة', 'ok' => $missingExtensions === [], 'detail' => $missingExtensions === [] ? 'مكتملة' : implode(', ', $missingExtensions)],
            ['key' => 'app_key', 'label' => 'مفتاح التشفير APP_KEY', 'ok' => $appKeySet, 'detail' => $appKeySet ? 'مضبوط' : 'مفقود'],
            ['key' => 'debug', 'label' => 'وضع الأمان APP_DEBUG', 'ok' => $debugSafe, 'detail' => config('app.debug') ? 'مفعّل' : 'معطّل (آمن)'],
            ['key' => 'storage', 'label' => 'صلاحيات الكتابة في storage', 'ok' => $storageWritable, 'detail' => $storageWritable ? 'قابلة للكتابة' : 'غير قابلة للكتابة'],
            ['key' => 'database', 'label' => 'اتصال قاعدة البيانات', 'ok' => $dbOk, 'detail' => $dbOk ? $driver : 'فشل الاتصال'],
        ];

        $allCoreOk = collect($checks)->every(fn (array $c): bool => $c['ok']);

        return [
            'ok' => $allCoreOk,
            'hosting_mode' => $hostingMode,
            'hosting_mode_label' => $schedulerActive
                ? 'تشغيل كامل (العامل والجدولة نشطان)'
                : 'وضع التشغيل المحدود (فعّل cron أو worker للجدولة التلقائية؛ النسخ اليدوي متاح دائمًا)',
            'db_driver' => $driver,
            'scheduler_active' => $schedulerActive,
            'scheduler_last_tick' => $lastTick,
            'queued_jobs' => $queuedJobs,
            'failed_jobs' => $failedJobs,
            'pending_schedules' => $pendingSchedules,
            'kill_switch_paused' => $ownerId !== null ? $this->killSwitch->isPaused($ownerId) : false,
            'checks' => $checks,
        ];
    }

    private function databaseReachable(): bool
    {
        try {
            DB::select('SELECT 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function lastSchedulerTick(): ?string
    {
        try {
            $value = Cache::get(self::HEARTBEAT_CACHE_KEY);

            return is_string($value) && $value !== '' ? $value : null;
        } catch (Throwable) {
            return null;
        }
    }
}
