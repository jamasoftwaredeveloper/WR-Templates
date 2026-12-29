<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\User;
use App\Sync\ChangeLedger;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ChangeLedger::class);
    }

    public function boot(): void
    {
        Relation::morphMap(['user' => User::class]);

        $ledger = $this->app->make(ChangeLedger::class);
        $ledger->observe();

        RateLimiter::for('login', function (Request $request): array {
            $identity = $request->user()?->getAuthIdentifier() ?? $request->input('email');

            return [
                Limit::perMinute(5)->by('login:'.(is_string($identity) ? mb_strtolower($identity) : '').'|'.$request->ip()),
                Limit::perMinute(30)->by('login-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('refresh', fn (Request $request): Limit => Limit::perMinute(20)->by($request->ip()));

        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(240)->by($request->user()?->getAuthIdentifier() ?: $request->ip()));
    }
}
