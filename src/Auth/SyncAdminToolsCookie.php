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
        if ($event->guard === 'web' && $this->isAdministrator($event->user)) {
            SignedCache::add(config('laravel-diagnostics.cookie_name'));
        }
    }

    public function onLogout(Logout $event): void
    {
        if ($event->guard === 'web' && ! app()->runningInConsole() && $this->isAdministrator($event->user)) {
            SignedCache::forget();
        }
    }

    private function isAdministrator(mixed $user): bool
    {
        $field = config('laravel-diagnostics.admin_field');
        $expected = config('laravel-diagnostics.admin_value');

        return $user instanceof Model
            && is_string($field)
            && is_scalar($expected)
            && array_key_exists($field, $user->getRawOriginal())
            && $user->getRawOriginal($field) === $expected;
    }
}
