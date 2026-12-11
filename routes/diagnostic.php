<?php

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Route;
use Nanovision\LaravelDiagnostics\Http\Controllers\HealthStatusController;
use Nanovision\LaravelDiagnostics\Http\Controllers\InfoController;
use Nanovision\LaravelDiagnostics\Http\Controllers\WdController;

Route::middleware('web')->prefix('diagnostic')->group(function (): void {
    Route::post('wd', WdController::class)
        ->withoutMiddleware([PreventRequestForgery::class, VerifyCsrfToken::class]);

    Route::match(['GET', 'HEAD', 'POST'], 'info', InfoController::class)
        ->middleware(config('laravel-diagnostics.info_middleware', []))
        ->name('laravel-diagnostics.info');

    Route::post('health-status', HealthStatusController::class)
        ->withoutMiddleware([PreventRequestForgery::class, VerifyCsrfToken::class]);
});
