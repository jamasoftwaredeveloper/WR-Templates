<?php

namespace App\Providers;

use Native\Desktop\Contracts\ProvidesPhpIni;
use Native\Desktop\Facades\Window;

class NativeAppServiceProvider implements ProvidesPhpIni
{
    /**
     * Executed once the native application has been booted.
     */
    public function boot(): void
    {
        Window::open()
            ->title(config('app.name'))
            ->width(1366)
            ->height(860)
            ->minWidth(1024)
            ->minHeight(640)
            ->rememberState()
            ->preventLeaveDomain()
            ->suppressNewWindows();
    }

    /**
     * Return an array of php.ini directives to be set.
     */
    public function phpIni(): array
    {
        return [
            'memory_limit' => '256M',
        ];
    }
}
