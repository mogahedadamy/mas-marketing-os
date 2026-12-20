<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\AI\AiStage;
use App\Modules\Orchestration\SubmitWork;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class MySqlConcurrentAiTest extends TestCase
{
    use DatabaseMigrations;

    public function test_two_independent_workers_only_call_each_ai_stage_once(): void
    {
        if (config('database.default') !== 'mysql') {
            $this->markTestSkipped('Requires the dedicated MySQL 8.4 test database.');
        }
        $version = DB::selectOne('SELECT VERSION() AS server_version')->server_version;
        $this->assertStringStartsWith('8.4.', $version, 'Test requires MySQL 8.4, not a substitute.');
        config([
            'mas_ai.driver' => 'ai', 'mas_ai.provider' => 'openai',
            'mas_ai.model' => 'test-model', 'mas_ai.openai_key' => 'fake-concurrency-key',
        ]);
        Queue::fake();
        $owner = User::query()->create([
            'name' => 'Concurrency fixture', 'email' => 'concurrency@example.test', 'password' => 'fixture-password',
        ]);
        $conversation = $owner->conversations()->create(['title' => 'Concurrency fixture']);
        $run = app(SubmitWork::class)->submit($conversation, 'Write a fixture post', [
            'expected_mode' => 'ai', 'expected_provider' => 'openai', 'expected_model' => 'test-model',
        ]);

        foreach (AiStage::cases() as $stage) {
            $this->runConcurrentWorkers($run->id, $stage);
            $this->assertDatabaseHas('tasks', [
                'pipeline_run_id' => $run->id, 'department' => $stage->value, 'status' => 'completed',
            ]);
        }
        $this->assertSame('completed', $run->fresh()->status);
        $this->assertSame(1, $run->draft()->count());
        $this->assertSame('Shared MySQL fixture draft', $run->draft()->firstOrFail()->content);
        $this->assertSame('pending', $run->draft()->firstOrFail()->status);
        $this->assertSame(1, $conversation->messages()->where('role', 'cmo')->count());
        $this->assertDatabaseCount('mock_publications', 0);
    }

    private function runConcurrentWorkers(int $runId, AiStage $stage): void
    {
        $directory = sys_get_temp_dir().'/mas-mysql-test-'.bin2hex(random_bytes(12));
        mkdir($directory, 0700);
        $workers = [];
        try {
            foreach (['1', '2'] as $number) {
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
            $this->assertSame($stage->value."\n", file_get_contents($directory.'/calls'));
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
        ];
    }
}
