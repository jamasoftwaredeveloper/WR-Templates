<?php

declare(strict_types=1);

namespace Wr\Core;

use Illuminate\Support\ServiceProvider;

class CoreServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/wr.php', 'wr');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'wr');

        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/wr.php' => config_path('wr.php')], 'wr-config');
        }
    }
}
