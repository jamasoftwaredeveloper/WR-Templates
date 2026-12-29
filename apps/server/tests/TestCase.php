<?php

declare(strict_types=1);

namespace Tests;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected string $seeder = DatabaseSeeder::class;

    /** Sends a request with a bearer token, forgetting any guard cached by a previous request. */
    public function api(?string $token, string $method, string $uri, array $data = [], array $headers = [])
    {
        $this->app['auth']->forgetGuards();

        $headers = ['Accept' => 'application/json', ...$headers];

        if ($token !== null) {
            $headers['Authorization'] = 'Bearer '.$token;
        }

        return $this->json($method, '/api/v1/'.$uri, $data, $headers);
    }
}
