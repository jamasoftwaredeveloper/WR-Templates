<?php

declare(strict_types=1);

namespace Wr\Core\Tests;

use Wr\Core\Client\ClientServiceProvider;
use Wr\Core\CoreServiceProvider;

abstract class ClientTestCase extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [CoreServiceProvider::class, ClientServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('cache.default', 'array');
        $app['config']->set('wr-client.api_url', 'https://wr.test');
    }
}
