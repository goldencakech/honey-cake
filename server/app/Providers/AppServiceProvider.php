<?php

namespace App\Providers;

use App\Services\JwtService;
use App\Support\Firestore\FirestoreClient;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(FirestoreClient::class, fn () => FirestoreClient::fromConfig());
        $this->app->singleton(JwtService::class, fn () => JwtService::fromConfig());
    }

    public function boot(): void
    {
        // Brute force login: 5 percobaan/menit per email+IP.
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)
            ->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip()));

        RateLimiter::for('register', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));

        RateLimiter::for('enter', fn (Request $request) => Limit::perMinute(20)->by($request->ip()));

        RateLimiter::for('takeaway', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));

        // Rate limit per sesi meja (mitigasi QR difoto & dipakai dari luar).
        RateLimiter::for('customer', fn (Request $request) => Limit::perMinute(120)
            ->by('session:'.($request->attributes->get('auth')?->sessionId ?? $request->ip())));

        RateLimiter::for('orders', fn (Request $request) => Limit::perMinute(10)
            ->by('orders:'.($request->attributes->get('auth')?->sessionId ?? $request->ip())));
    }
}
