<?php

namespace Tests\Feature;

use App\Models\Draft;
use App\Models\Publication;
use App\Models\User;
use App\Modules\Orchestration\RunPipeline;
use App\Modules\Orchestration\SubmitWork;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class MySqlConcurrentPublishingTest extends TestCase
{
    use DatabaseMigrations;

    protected function tearDown(): void
    {
        Date::setTestNow();
        parent::tearDown();
    }

    public function test_two_independent_workers_never_publish_same_operation_twice(): void
    {
        if (config('database.default') !== 'mysql') {
            $this->markTestSkipped('Requires the isolated MySQL 8.4 test database.');
        }

        Date::setTestNow('2026-12-21T10:00:00+00:00');
        Queue::fake();
        config()->set('app.url', 'https://agency.example.test');
        config()->set('app.debug', false);
        config()->set('linkedin.enabled', true);
        config()->set('linkedin.publish_enabled', true);
        config()->set('linkedin.api_version', '202611');
        config()->set('linkedin.client_id', 'cid');
        config()->set('linkedin.client_secret', 'csecret');
        config()->set('linkedin.redirect_uri', 'https://agency.example.test/linkedin/callback');

        $owner = User::query()->create([
            'name' => 'Concurrency Owner',
            'email' => 'publish-concurrency@example.test',
            'password' => 'fixture-password-123',
        ]);

        DB::table('linkedin_connections')->insert([
            'user_id' => $owner->id,
            'identity' => Crypt::encrypt(['sub' => 'concurrent-sub', 'name' => 'Founder']),
            'granted_scopes' => json_encode(['openid', 'profile', 'w_member_social']),
            'access_token' => Crypt::encryptString('fixture-concurrent-token'),
            'expires_at' => now()->addDays(30)->timestamp,
        ]);

        $conversation = $owner->conversations()->create(['title' => 'Concurrent Publish']);
        $run = app(SubmitWork::class)->submit($conversation, 'Write a concurrent post');
        app(RunPipeline::class)->execute($run->id);
        $draft = Draft::query()->where('pipeline_run_id', $run->id)->firstOrFail();

        $this->actingAs($owner)->post("/drafts/{$draft->id}/edit", [
            'revision' => $draft->revision,
            'content' => 'Concurrent publish body',
            'execution_mode' => 'linkedin_api',
            'destination_account_key' => 'linkedin:personal',
            'schedule_timezone' => 'UTC',
        ])->assertRedirect();

        $draft->refresh();
        $this->actingAs($owner)->post("/drafts/{$draft->id}/approve", ['revision' => $draft->revision])->assertRedirect();
        $this->actingAs($owner)->post("/drafts/{$draft->id}/schedule", ['revision' => $draft->revision])->assertRedirect();
        $pub = Publication::query()->where('draft_id', $draft->id)->firstOrFail();

        $dir = sys_get_temp_dir().'/mas-pub-concurrency-'.bin2hex(random_bytes(6));
        mkdir($dir, 0700, true);
        try {
            $script = base_path('tests/Support/mysql_publish_worker.php');
            $env = [
                'APP_ENV' => 'testing',
                'APP_KEY' => (string) config('app.key'),
                'DB_CONNECTION' => 'mysql',
                'DB_HOST' => (string) config('database.connections.mysql.host'),
                'DB_PORT' => (string) config('database.connections.mysql.port'),
                'DB_DATABASE' => (string) config('database.connections.mysql.database'),
                'DB_USERNAME' => (string) config('database.connections.mysql.username'),
                'DB_PASSWORD' => (string) config('database.connections.mysql.password'),
            ];

            $w1 = new Process([PHP_BINARY, $script, (string) $pub->id, $dir, '1'], base_path(), $env);
            $w2 = new Process([PHP_BINARY, $script, (string) $pub->id, $dir, '2'], base_path(), $env);
            $w1->start();
            $w2->start();
            $w1->wait();
            $w2->wait();

            $this->assertTrue($w1->isSuccessful(), $w1->getErrorOutput());
            $this->assertTrue($w2->isSuccessful(), $w2->getErrorOutput());

            $calls = glob("{$dir}/call-*.txt") ?: [];
            $this->assertCount(1, $calls, 'Concurrent workers must execute the LinkedIn adapter at most once.');
            $pub->refresh();
            $this->assertSame('published', $pub->status);
            $this->assertSame(1, $pub->attempt_count);
            $this->assertNotNull($pub->external_post_id);
        } finally {
            array_map('unlink', glob("{$dir}/*") ?: []);
            @rmdir($dir);
        }
    }
}
