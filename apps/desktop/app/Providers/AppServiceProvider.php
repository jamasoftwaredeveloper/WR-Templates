<?php

namespace App\Providers;

use App\Http\Middleware\RequireSession;
use App\Http\Middleware\UseDeviceLocale;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Livewire::addPersistentMiddleware([UseDeviceLocale::class, RequireSession::class]);

        // Validation messages name fields the same way the forms do.
        foreach (['es', 'en'] as $locale) {
            $this->app['translator']->load('*', 'validation', $locale);
            $this->app['translator']->addLines(
                collect(__('ui.fields', [], $locale))->mapWithKeys(fn (string $label, string $field) => ["validation.attributes.{$field}" => $label])->all(),
                $locale,
            );
        }
    }
}
