<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Model::preventLazyLoading($this->app->runningUnitTests());

        RateLimiter::for('login', fn (Request $r) => [
            Limit::perMinute(5)->by('login:'.mb_strtolower((string) $r->string('email')).'|'.$r->ip()),
            Limit::perMinute(20)->by('login-ip:'.$r->ip()),
        ]);
        RateLimiter::for('uploads', fn (Request $r) => Limit::perMinute(20)->by('uploads:'.$r->user()?->id));
        RateLimiter::for('exports', fn (Request $r) => Limit::perMinute(20)->by('exports:'.$r->user()?->id));
        RateLimiter::for('api', fn (Request $r) => Limit::perMinute(300)->by('api:'.($r->user()?->id ?? $r->ip())));
    }
}
