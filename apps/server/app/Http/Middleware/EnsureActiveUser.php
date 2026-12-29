<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->is_active || ! $user->currentAccessToken() instanceof PersonalAccessToken) {
            abort(401, __('auth.failed'));
        }

        if (! $request->headers->has('X-Locale') && in_array($user->locale, ['es', 'en'], true)) {
            app()->setLocale($user->locale);
        }

        return $next($request);
    }
}
