<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\AI\AiConfiguration;
use App\Modules\AI\AiFailure;
use App\Modules\AI\AiStage;
use App\Modules\Orchestration\SubmitWork;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class MySqlConcurrentAiTest extends TestCase
{
    use DatabaseMigrations;

    private const FIXTURE_TIME = '2026-12-20T10:00:00+00:00';

    protected function tearDown(): void
    {
        Date::setTestNow();
        parent::tearDown();
    }

    public function test_two_independent_workers_only_call_each_ai_stage_once(): void
    {
        $this->requireMySql();
        $this->configureFakeProvider(100, 1000);
        Queue::fake();
        $owner = User::query()->create([
            'name' => 'Concurrency fixture', 'email' => 'concurrency@example.test', 'password' => 'fixture-password',
        ]);
        $conversation = $owner->conversations()->create(['title' => 'Concurrency fixture']);
        $run = app(SubmitWork::class)->submit($conversation, 'Write a fixture post', [
            'expected_mode' => 'ai', 'expected_provider' => 'openai', 'expected_model' => 'test-model',
            'expected_settings_version' => app(AiConfiguration::class)->publicStatus($owner->id)['settings_version'],
        ]);

        foreach (AiStage::contentStages() as $stage) {
            $calls = $this->runConcurrentWorkers([$run->id, $run->id], $stage);
            $this->assertSame([$run->id.':'.$stage->value], $calls);
            $this->assertDatabaseHas('tasks', [
                'pipeline_run_id' => $run->id, 'department' => $stage->value, 'status' => 'completed',
            ]);
        }
        $this->assertSame('completed', $run->fresh()->status);
        $this->assertSame(1, $run->draft()->count());
        $this->assertSame('Shared MySQL fixture draft', $run->draft()->firstOrFail()->content);
        $this->assertSame('pending', $run->draft()->firstOrFail()->status);
        $this->assertSame(1, $conversation->messages()->where('role', 'cmo')->count());
        $this->assertDatabaseCount('provider_attempts', 3);
        $this->assertSame(3, DB::table('provider_attempts')->whereNotNull('dispatched_at')->count());
        $this->assertDatabaseCount('provider_monthly_usage', 1);
        $this->assertDatabaseHas('provider_monthly_usage', [
            'user_id' => $owner->id, 'month' => '2026-12', 'attempts' => 3, 'reserved_cents' => 30,
        ]);
        $this->assertDatabaseCount('mock_publications', 0);
    }

    public function test_two_runs_share_one_owner_budget_without_overbooking(): void
    {
        $this->requireMySql();
        $this->configureFakeProvider(1, 10);
        Queue::fake();

        $owner = User::query()->create([
            'name' => 'Budget concurrency fixture', 'email' => 'budget-concurrency@example.test',
            'password' => 'fixture-password',
        ]);
        $runIds = [];
        foreach (['First fixture', 'Second fixture'] as $title) {
            $conversation = $owner->conversations()->create(['title' => $title]);
            $run = app(SubmitWork::class)->submit($conversation, 'Write a fixture post', [
                'expected_mode' => 'ai', 'expected_provider' => 'openai', 'expected_model' => 'test-model',
                'expected_settings_version' => app(AiConfiguration::class)->publicStatus($owner->id)['settings_version'],
            ]);
            $runIds[] = $run->id;
        }

        // Different run locks must not permit both workers to reserve the same owner's last request.
        $calls = $this->runConcurrentWorkers($runIds, AiStage::Plan);
        $this->assertCount(1, $calls, 'Only one fake provider invocation is allowed by this owner quota.');
        [$winnerId, $stage] = explode(':', $calls[0]);
        $this->assertSame(AiStage::Plan->value, $stage);
        $winnerId = (int) $winnerId;
        $this->assertContains($winnerId, $runIds);
        $loserId = $runIds[0] === $winnerId ? $runIds[1] : $runIds[0];

        $this->assertDatabaseCount('provider_attempts', 1);
        $this->assertSame(1, DB::table('provider_attempts')->whereNotNull('dispatched_at')->count());
        $this->assertDatabaseCount('provider_monthly_usage', 1);
        $this->assertDatabaseHas('provider_monthly_usage', [
            'user_id' => $owner->id, 'month' => '2026-12', 'attempts' => 1, 'reserved_cents' => 10,
        ]);
        $this->assertDatabaseHas('provider_attempts', [
            'user_id' => $owner->id, 'pipeline_run_id' => $winnerId,
            'stage' => AiStage::Plan->value, 'month' => '2026-12', 'reserved_cents' => 10,
        ]);
        $this->assertDatabaseMissing('provider_attempts', ['pipeline_run_id' => $loserId]);
        $this->assertDatabaseHas('pipeline_runs', [
            'id' => $loserId, 'status' => 'failed', 'error' => AiFailure::BUDGET,
        ]);
        $this->assertDatabaseHas('tasks', [
            'pipeline_run_id' => $loserId, 'department' => AiStage::Plan->value, 'status' => 'failed',
        ]);
        $this->assertDatabaseHas('tasks', [
            'pipeline_run_id' => $winnerId, 'department' => AiStage::Plan->value, 'status' => 'completed',
        ]);
        $this->assertDatabaseCount('drafts', 0);
        $this->assertDatabaseCount('mock_publications', 0);
    }

    private function configureFakeProvider(int $requests, int $budgetCents): void
    {
        // Fixed shared UTC month so a CI job spanning midnight cannot reset allowance mid-test.
        Date::setTestNow(self::FIXTURE_TIME);
        config([
            'mas_ai.driver' => 'ai', 'mas_ai.provider' => 'openai',
            'mas_ai.model' => 'test-model', 'mas_ai.openai_key' => 'fake-concurrency-key',
            'mas_ai.legacy_enabled' => true,
            'mas_ai.legacy_monthly_request_limit' => $requests,
            'mas_ai.legacy_monthly_budget_cents' => $budgetCents,
            'mas_ai.legacy_per_request_cents' => 10,
        ]);
    }

    private function requireMySql(): void
    {
        if (config('database.default') !== 'mysql') {
            $this->markTestSkipped('Requires the dedicated MySQL 8.4 test database.');
        }
        $version = DB::selectOne('SELECT VERSION() AS server_version')->server_version;
        $this->assertStringStartsWith('8.4.', $version, 'Test requires MySQL 8.4, not a substitute.');
    }

    /**
     * Run two independent OS processes, each targeting its own run ID.
     *
     * @param array{int,int} $runIds
     * @return list<string> The actual fake provider invocation markers.
     */
    private function runConcurrentWorkers(array $runIds, AiStage $stage): array
    {
        $directory = sys_get_temp_dir().'/mas-mysql-test-'.bin2hex(random_bytes(12));
        mkdir($directory, 0700);
        $workers = [];
        try {
            foreach ($runIds as $index => $runId) {
                $number = (string) ($index + 1);
                $worker = new Process(
                    [PHP_BINARY, base_path('tests/Support/mysql_ai_worker.php'), (string) $runId, $stage->value, $directory, $number],
                    base_path(), $this->workerEnvironment(), null, 25,
                );
                $workers[] = $worker;
                $worker->start();
            }
            $deadline = microtime(true) + 15;
            do {
                clearstatcache();
                $ready = is_file($directory.'/ready-1') && is_file($directory.'/ready-2');
                if (! $ready) {
                    usleep(10000);
                }
            } while (! $ready && microtime(true) < $deadline && $workers[0]->isRunning() && $workers[1]->isRunning());
            $this->assertTrue($ready, 'Both independent MySQL workers must reach the start barrier.');
            touch($directory.'/go');
            foreach ($workers as $worker) {
                $this->assertSame(0, $worker->wait(), 'The fake provider worker must exit successfully.');
            }
            $path = $directory.'/calls';

            return is_file($path) ? file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
        } finally {
            foreach ($workers as $worker) {
                $worker->stop(1);
            }
            foreach (glob($directory.'/*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($directory);
        }
    }

    private function workerEnvironment(): array
    {
        $db = config('database.connections.mysql');

        return [
            'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_KEY' => config('app.key'),
            'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'mas_foundation_test',
            'DB_USERNAME' => 'mas_ci', 'DB_HOST' => $db['host'], 'DB_PORT' => (string) $db['port'],
            'DB_PASSWORD' => $db['password'] ?? '', 'DB_URL' => '', 'DB_SOCKET' => '',
            'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'database',
            'MAS_AI_DRIVER' => 'ai', 'MAS_AI_PROVIDER' => 'openai', 'MAS_AI_MODEL' => 'test-model',
            'MAS_AI_OPENAI_KEY' => 'fake-concurrency-key',
            'MAS_MYSQL_FIXTURE_TIME' => self::FIXTURE_TIME,
            'MAS_AI_LEGACY_ENABLED' => 'true',
            'MAS_AI_LEGACY_MONTHLY_REQUEST_LIMIT' => (string) config('mas_ai.legacy_monthly_request_limit'),
            'MAS_AI_LEGACY_MONTHLY_BUDGET_CENTS' => (string) config('mas_ai.legacy_monthly_budget_cents'),
            'MAS_AI_LEGACY_PER_REQUEST_CENTS' => (string) config('mas_ai.legacy_per_request_cents'),
        ];
    }
}
