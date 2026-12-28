<?php

declare(strict_types=1);

namespace IAlert\Laravel\Tests;

use IAlert\Laravel\IAlertServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [IAlertServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set([
            'ialert.secret_key' => 'ia_sk_test',
            'ialert.public_key' => 'ia_pk_test',
            'ialert.identity_secret' => 'ia_id_test',
            'ialert.base_url' => 'https://ialert.test/api/v1',
            'ialert.webhook.secret' => 'whsec_old, whsec_new',
            'cache.default' => 'array',
        ]);
    }
}
