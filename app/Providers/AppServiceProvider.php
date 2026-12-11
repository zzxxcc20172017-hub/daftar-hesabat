<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(\App\Support\Tenant::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // حدود طلبات مستقلة لكل نوع (عدّاد منفصل لكل واحد)
        \Illuminate\Support\Facades\RateLimiter::for('auth', fn ($r) => \Illuminate\Cache\RateLimiting\Limit::perMinute(30)->by('auth|'.$r->ip()));
        \Illuminate\Support\Facades\RateLimiter::for('reset-code', fn ($r) => [
            \Illuminate\Cache\RateLimiting\Limit::perMinutes(10, 3)->by('reset|'.strtolower((string) $r->input('email'))),
            \Illuminate\Cache\RateLimiting\Limit::perMinutes(10, 10)->by('reset-ip|'.$r->ip()),
        ]);
        //
    }
}
