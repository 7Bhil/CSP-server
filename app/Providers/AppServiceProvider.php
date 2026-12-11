<?php

namespace App\Providers;

use App\Support\LoginNormalizer;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('login', function (Request $request): array {
            $normalizedLogin = app(LoginNormalizer::class)->normalize(
                (string) $request->input('login', ''),
            );
            $ip = (string) $request->ip();

            return [
                Limit::perMinute(5)->by($normalizedLogin.'|'.$ip),
                Limit::perMinute(20)->by($ip),
            ];
        });

        RateLimiter::for('change-password', function (Request $request): Limit {
            return Limit::perMinute(5)->by((string) ($request->user()?->id ?? $request->ip()));
        });
    }
}
