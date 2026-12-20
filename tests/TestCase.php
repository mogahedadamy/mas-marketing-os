<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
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

        return $app;
    }
}
