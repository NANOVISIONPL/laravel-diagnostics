<?php

namespace Nanovision\LaravelDiagnostics;

use Illuminate\Auth\Events\Login;
use Illuminate\Support\ServiceProvider;
use Nanovision\LaravelDiagnostics\Auth\SyncAdminToolsCookie;
use Nanovision\LaravelDiagnostics\Console\HealthStatus;

final class DiagnosticsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/laravel-diagnostics.php', 'laravel-diagnostics');
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'laravel-diagnostics');
        $this->loadRoutesFrom(__DIR__ . '/../routes/diagnostic.php');

        $this->commands([HealthStatus::class]);
        $this->app['events']->listen(Login::class, SyncAdminToolsCookie::class);

        $this->publishes([
            __DIR__ . '/../config/laravel-diagnostics.php' => config_path('laravel-diagnostics.php'),
        ], 'laravel-diagnostics-config');
    }
}
