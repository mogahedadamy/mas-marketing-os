<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();
        $config = $app['config'];
        $driver = $config->get('database.default');
        $db = $config->get("database.connections.{$driver}", []);

        // DatabaseMigrations performs destructive migrations. Never permit
        // a test using an externally supplied database URL or non-test DB.
        $sqlite = $driver === 'sqlite' && ($db['database'] ?? null) === ':memory:';
        $mysql = $driver === 'mysql'
            && ($db['database'] ?? null) === 'mas_foundation_test'
            && ($db['username'] ?? null) === 'mas_ci'
            && in_array($db['host'] ?? null, ['127.0.0.1', 'localhost'], true)
            && empty($db['unix_socket']);

        if (! $app->environment('testing') || ! empty($db['url']) || (! $sqlite && ! $mysql)) {
            throw new RuntimeException('Refusing migrations: configure an isolated MAS test database.');
        }

        // Tests may explicitly opt into AI with fake credentials, but never
        // inherit a developer's real provider key or make a stray HTTP call.
        $config->set('mas_ai.driver', 'mock');
        $config->set('mas_ai.legacy_enabled', false);
        $config->set('mas_ai.legacy_monthly_request_limit', 0);
        $config->set('mas_ai.legacy_monthly_budget_cents', 0);
        $config->set('mas_ai.legacy_per_request_cents', 0);
        $config->set('mas_ai.provider', null);
        $config->set('mas_ai.model', null);
        $config->set('mas_ai.openai_key', null);
        $config->set('linkedin.enabled', false);
        $config->set('linkedin.publish_enabled', false);
        $config->set('linkedin.analytics_enabled', false);
        $config->set('linkedin.client_id', null);
        $config->set('linkedin.client_secret', null);
        $config->set('linkedin.redirect_uri', null);
        Http::preventStrayRequests();

        return $app;
    }
}
