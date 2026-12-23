<?php

namespace App\Providers;

use App\Services\ImageProcessor;
use App\Services\Tayon\FakeTayonMedia;
use App\Services\Tayon\TayonLaunch;
use App\Services\Tayon\TayonLaunchClient;
use App\Services\Tayon\TayonMedia;
use App\Services\Tayon\TayonMediaClient;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(TayonMedia::class, function () {
            return config('services.tayon.fake')
                ? new FakeTayonMedia
                : new TayonMediaClient(config('services.tayon.api_url'));
        });
        $this->app->bind(TayonLaunch::class, fn () => new TayonLaunchClient(
            (string) config('services.tayon_launch.app_url'),
            config('services.tayon_launch.secret'),
        ));
        $this->app->bind(ImageProcessor::class, fn () => ImageProcessor::fromConfig());
    }

    public function boot(): void
    {
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        // raw upload requests (the per-hour image allowance is App\Support\Limits)
        RateLimiter::for('uploads', fn (Request $r) => [
            Limit::perMinute(120)->by($r->user()?->id ?: $r->ip()),
            Limit::perHour(1000)->by($r->ip()),
        ]);
    }
}
