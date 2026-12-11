<?php

namespace Nanovision\LaravelDiagnostics\Auth;

use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Database\Eloquent\Model;
use Nanovision\SignedCache\SignedCache;

final class SyncAdminToolsCookie
{
    public function handle(Login $event): void
    {
        if ($event->guard !== 'web' || ! $event->user instanceof Model) {
            return;
        }

        $field = config('laravel-diagnostics.admin_field');
        if (! is_string($field) || ! array_key_exists($field, $event->user->getRawOriginal())) {
            return;
        }

        $expected = config('laravel-diagnostics.admin_value');
        if (is_scalar($expected) && $event->user->getRawOriginal($field) === $expected) {
            SignedCache::add(config('laravel-diagnostics.cookie_name'));

            return;
        }

        SignedCache::forget();
    }

    public function onLogout(Logout $event): void
    {
        if ($event->guard === 'web' && ! app()->runningInConsole()) {
            SignedCache::forget();
        }
    }
}
