<?php

declare(strict_types=1);

namespace Wr\Core\Client;

use Illuminate\Support\ServiceProvider;

/** Offline client services. Registered only by the device applications, never by the server. */
class ClientServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../config/wr-client.php', 'wr-client');

        $this->app->singleton(ClientState::class);
        $this->app->singleton(DeviceVault::class);
        $this->app->singleton(Baselines::class);
        $this->app->singleton(SessionStore::class);
        $this->app->singleton(ApiClient::class);
        $this->app->singleton(LocalWriter::class);
        $this->app->singleton(SyncClient::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../../database/client-migrations');
        $this->app->make(Baselines::class)->observe();
    }
}
