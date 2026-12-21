<?php

// CLI-only helper for the dedicated MySQL concurrent publishing test; never contacts real LinkedIn.
use App\Modules\Publishing\PublicationWorker;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$db = config('database.connections.mysql');
if (PHP_SAPI !== 'cli'
    || ! $app->environment('testing')
    || config('database.default') !== 'mysql'
    || ($db['database'] ?? null) !== 'mas_foundation_test'
    || ($db['username'] ?? null) !== 'mas_ci'
    || ! in_array($db['host'] ?? null, ['127.0.0.1', 'localhost'], true)
    || ! empty($db['url'])
    || ! empty($db['unix_socket'])) {
    exit(2);
}

if ($argc !== 4 || ! ctype_digit($argv[1]) || ! is_dir($argv[2]) || ! in_array($argv[3], ['1', '2'], true)) {
    exit(3);
}

[, $publicationId, $directory, $worker] = $argv;
Date::setTestNow('2026-12-21T10:00:00+00:00');
config()->set('app.url', 'https://agency.example.test');
config()->set('app.debug', false);
config()->set('linkedin.enabled', true);
config()->set('linkedin.publish_enabled', true);
config()->set('linkedin.api_version', '202611');
config()->set('linkedin.client_id', 'cid');
config()->set('linkedin.client_secret', 'csecret');
config()->set('linkedin.redirect_uri', 'https://agency.example.test/linkedin/callback');
Queue::fake();
Http::preventStrayRequests();

Http::fake([
    'https://api.linkedin.com/rest/posts' => function () use ($directory, $worker) {
        file_put_contents("{$directory}/call-{$worker}-".bin2hex(random_bytes(4)).'.txt', $worker);
        usleep(120000);

        return Http::response('', 201, ['x-restli-id' => "urn:li:share:concurrent-{$worker}"]);
    },
]);

$app->make(PublicationWorker::class)->execute((int) $publicationId);
