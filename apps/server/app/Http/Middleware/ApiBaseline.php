<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Enforces HTTPS in production and picks the response language. */
class ApiBaseline
{
    public function handle(Request $request, Closure $next): Response
    {
        if (app()->isProduction() && config('server.force_https') && ! $request->isSecure()) {
            abort(400, 'HTTPS is required.');
        }

        $requested = $request->headers->get('X-Locale');
        $locale = $requested ?? config('app.locale');

        app()->setLocale(in_array($locale, ['es', 'en'], true) ? $locale : 'es');

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
