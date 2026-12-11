<?php

namespace Nanovision\LaravelDiagnostics\Http\Controllers;

use Nanovision\SignedCache\SignedCache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Console\Output\StreamOutput;
use Symfony\Component\HttpFoundation\Response;

final class HealthStatusController
{
    public function __invoke(Request $request): Response
    {
        abort_unless(app()->isLocal() && SignedCache::check(config('laravel-diagnostics.cookie_name'), 30 * 86400), 404);

        ob_start();
        try {
            $output = new StreamOutput(fopen('php://output', 'wb'));
            $exitCode = Artisan::call('health:status', [], $output);
            $report = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        if ($request->wantsJson()) {
            return response()->json(['stdout' => $report, 'exit_code' => $exitCode]);
        }

        return response($report, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
