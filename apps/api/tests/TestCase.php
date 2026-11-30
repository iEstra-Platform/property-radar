<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use LogicException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        if (! $app->environment('testing') || $app['config']->get('database.connections.pgsql.database') !== 'propertyradar_test') {
            throw new LogicException('Tests require the isolated propertyradar_test database and testing environment.');
        }

        return $app;
    }
}
