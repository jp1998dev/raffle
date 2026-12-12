<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\ConfigurationUrlParser;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();
        $name = $app['config']->get('database.default');
        $config = (new ConfigurationUrlParser)->parseConfiguration($app['config']->get("database.connections.{$name}", []));

        if (($config['driver'] ?? null) !== 'sqlite' || ($config['database'] ?? null) !== ':memory:') {
            throw new RuntimeException('Tests require an isolated in-memory SQLite database.');
        }

        return $app;
    }
}
