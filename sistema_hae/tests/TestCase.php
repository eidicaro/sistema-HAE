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
        $db = $config->get("database.connections.$driver.database");
        $isolado = ($driver === 'sqlite' && $db === ':memory:' && ! $config->get('database.connections.sqlite.url'))
            || ($driver === 'mysql' && str_ends_with((string) $db, '_test')
                && in_array($config->get('database.connections.mysql.host'), ['127.0.0.1', 'localhost'], true)
                && ! $config->get('database.connections.mysql.url'));
        if (! $app->environment('testing') || ! $isolado) {
            throw new RuntimeException('A suíte exige SQLite em memória ou MySQL local dedicado com sufixo _test.');
        }

        return $app;
    }
}
