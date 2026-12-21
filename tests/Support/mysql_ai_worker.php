<?php

// CLI-only helper for the dedicated MySQL test; never contact any real provider.
use App\Modules\AI\AiStage;
use App\Modules\AI\ProviderGateway;
use App\Modules\Orchestration\AI\RunAiPipeline;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$db = config('database.connections.mysql');
if (PHP_SAPI !== 'cli' || ! $app->environment('testing')
    || config('database.default') !== 'mysql' || ($db['database'] ?? null) !== 'mas_foundation_test'
    || ($db['username'] ?? null) !== 'mas_ci' || ! in_array($db['host'] ?? null, ['127.0.0.1', 'localhost'], true)
    || getenv('MAS_MYSQL_FIXTURE_TIME') !== '2026-12-20T10:00:00+00:00'
    || ! empty($db['url']) || ! empty($db['unix_socket']) || config('mas_ai.openai_key') !== 'fake-concurrency-key') {
    exit(2);
}
if ($argc !== 5 || ! ctype_digit($argv[1]) || AiStage::tryFrom($argv[2]) === null
    || ! is_dir($argv[3]) || ! in_array($argv[4], ['1', '2'], true)) {
    exit(3);
}
[, $runId, $stage, $directory, $worker] = $argv;
Date::setTestNow(getenv('MAS_MYSQL_FIXTURE_TIME'));
Http::preventStrayRequests();
Queue::fake();

$app->instance(ProviderGateway::class, new class($directory, (int) $runId) implements ProviderGateway
{
    public function __construct(private readonly string $directory, private readonly int $runId) {}

    public function generate(string $provider, string $model, AiStage $stage, string $instructions, array $context, int $runId, string $claimToken): array
    {
        if ($runId !== $this->runId || $claimToken === '') {
            throw new RuntimeException('Incorrect provider run identity.');
        }
        if (DB::transactionLevel() !== 0) {
            throw new RuntimeException('Provider ran inside a database transaction.');
        }
        file_put_contents($this->directory.'/calls', $this->runId.':'.$stage->value."\n", FILE_APPEND | LOCK_EX);
        // Keep the winner's claim active while the second independent worker contends.
        usleep(600000);

        return match ($stage) {
            AiStage::Plan => ['plan' => 'Shared MySQL fixture plan'],
            AiStage::Write => ['draft' => 'Shared MySQL fixture draft'],
            AiStage::Review => ['feedback' => 'Reviewed', 'suitable_for_owner_review' => true],
        };
    }
});
touch($directory.'/ready-'.$worker);
$deadline = microtime(true) + 15;
while (! is_file($directory.'/go')) {
    if (microtime(true) > $deadline) {
        exit(4);
    }
    usleep(10000);
    clearstatcache();
}
$app->make(RunAiPipeline::class)->execute((int) $runId, $stage);
