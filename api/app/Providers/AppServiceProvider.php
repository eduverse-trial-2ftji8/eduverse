<?php

namespace App\Providers;

use App\Services\Networking\DnsResolver;
use App\Services\Networking\NativeDnsResolver;
use App\Services\Payments\GatewayManager;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(GatewayManager::class);
        $this->app->bind(DnsResolver::class, NativeDnsResolver::class);
    }

    public function boot(): void
    {
        // Default API limiter: generous for authenticated users, tighter for
        // anonymous callers so the public site cannot be used to hammer the app.
        RateLimiter::for('api', function (Request $request) {
            return $request->user()
                ? Limit::perMinute(240)->by('user:'.$request->user()->id)
                : Limit::perMinute(60)->by('ip:'.$request->ip());
        });
    }
}
