<?php

namespace Nanovision\LaravelDiagnostics\Http\Controllers;

use Doctrine\SqlFormatter\SqlFormatter;
use Exception;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Nanovision\SignedCache\SignedCache;
use SensioLabs\AnsiConverter\AnsiToHtmlConverter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class InfoController
{
    private const CSP = "object-src 'none'; base-uri 'self'; frame-ancestors 'self'";

    private const CSP_REPORT_ONLY =
        "default-src 'self'; "
        . "script-src 'self' https://cdnjs.cloudflare.com https://cdn.jsdelivr.net; "
        . "style-src 'self' 'unsafe-inline' https://fonts.bunny.net https://fonts.googleapis.com https://cdnjs.cloudflare.com https://cdn.jsdelivr.net; "
        . "connect-src 'self'; "
        . "font-src 'self' https://fonts.bunny.net https://fonts.gstatic.com data:; "
        . "img-src 'self' data: blob:; "
        . "frame-src 'self' blob:; "
        . "worker-src 'self' blob:; "
        . self::CSP
        . "; form-action 'self'";

    public function __invoke(Request $request): Response
    {
        try {
            return $this->respond($request);
        } catch (NotFoundHttpException $exception) {
            $handler = app(ExceptionHandler::class);
            $handler->report($exception);
            $response = $handler->render($request, $exception);

            if (method_exists($response, 'withException')) {
                $response->withException($exception);
            }

            return $response->getStatusCode() === 404
                && str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')
                ? $this->withCspHeaders($response)
                : $response;
        }
    }

    private function respond(Request $request): Response
    {
        if (! $request->isMethod('POST')) {
            Log::setDefaultDriver('null');
        }

        abort_unless(app()->isLocal() && SignedCache::check(config('laravel-diagnostics.cookie_name'), 48 * 3600), 404);

        if ($request->isMethod('POST')) {
            $request->session()->flash('laravel-diagnostics.report', $this->runAction($request->input('action')));

            return redirect()->route('laravel-diagnostics.info', status: 303);
        }

        $report = $request->session()->pull('laravel-diagnostics.report');
        if ($report !== null) {
            $report['output'] = (new AnsiToHtmlConverter())->convert($report['output']);
        }

        return $this->withCspHeaders(response()->view('laravel-diagnostics::info', ['report' => $report]));
    }

    private function withCspHeaders(Response $response): Response
    {
        if (config('laravel-diagnostics.csp_enforce') && ! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', self::CSP);
        }

        if (config('laravel-diagnostics.csp_report_only')) {
            $response->headers->set('Content-Security-Policy-Report-Only', self::CSP_REPORT_ONLY);
        }

        return $response;
    }

    private function runAction(mixed $action): array
    {
        return match ($action) {
            'migrate:status' => $this->artisanCommand('migrate:status'),
            'migrate' => $this->artisanCommand('migrate'),
            'log:show' => $this->artisanCommand('log:show', ['--short' => true]),
            'phpExtensions' => [
                'output' => collect(get_loaded_extensions())
                    ->map(fn ($extension) => "$extension, wersja: " . phpversion($extension))
                    ->join("\n"),
                'messages' => [],
            ],
            default => abort(404),
        };
    }

    private function bindedSQL($query, $bindings)
    {
        return str($query)->replaceArray('?', collect(DB::prepareBindings($bindings))
            ->map(fn ($binding) => is_numeric($binding) ? $binding : str($binding)
                ->replace(['\\', "'"], ['\\\\', "\'"])->prepend("'")->append("'")->__toString())
            ->toArray())->value;
    }

    private function artisanCommand(string $name, array $params = []): array
    {
        $output = '';
        $messages = [];
        DB::enableQueryLog();
        try {
            DB::transaction(function () use ($name, $params) {
                Artisan::call($name, [...$params, '--ansi' => '']);
            });
            $output = Artisan::output();
        } catch (Exception $e) {
            $queries = DB::getQueryLog();
            $exception = $e->getMessage();
            if (stripos($exception, 'SQL:') !== false) {
                $exception = explode('SQL:', $exception, 2);
                $exception[1] = (new SqlFormatter())->format(trim($exception[1], ')'));
                $exception = implode('SQL:', $exception);
            }
            $messages[] = $exception;
            foreach ($queries as $query) {
                $messages[] = (new SqlFormatter())->format($this->bindedSQL($query['query'], $query['bindings']));
            }
        }
        DB::disableQueryLog();

        return ['output' => $output, 'messages' => $messages];
    }
}
