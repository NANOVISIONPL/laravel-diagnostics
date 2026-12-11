# Laravel Diagnostics

Local diagnostics tools for Laravel. Requires PHP 8.3+ and Laravel 13.

## Installation

```sh
composer config repositories.laravel-diagnostics git https://github.com/NANOVISIONPL/laravel-diagnostics.git
composer config repositories.signed-cache git https://github.com/NANOVISIONPL/signed-cache.git
composer require nanovisionpl/laravel-diagnostics:dev-main nanovisionpl/signed-cache:dev-main
```

## Usage

- `GET /diagnostic/info` opens the Artisan page.
- `POST /diagnostic/health-status` returns the health report. You can also run `php artisan health:status`.

The HTTP endpoints require the `local` environment and a signed `adminTools` cookie issued by your application.
