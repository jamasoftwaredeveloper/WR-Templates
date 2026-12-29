<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class UseDeviceLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = session('locale', $request->user()?->locale ?? config('app.locale'));

        if (in_array($locale, ['es', 'en'], true)) {
            app()->setLocale($locale);
        }

        return $next($request);
    }
}
