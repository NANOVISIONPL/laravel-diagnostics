<?php

namespace Nanovision\LaravelDiagnostics\Http\Controllers;

use Nanovision\SignedCache\SignedCache;
use Nanovision\LaravelDiagnostics\Services\WebDav\ChunkedUpload;
use Nanovision\LaravelDiagnostics\Services\WebDav\DavTransportRequest;
use Nanovision\LaravelDiagnostics\Services\WebDav\WebDavServer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

final class WdController
{
    private const DAV_METHODS = [
        'OPTIONS', 'PROPFIND', 'PROPPATCH', 'GET', 'HEAD',
        'PUT', 'MKCOL', 'MOVE', 'COPY', 'DELETE',
    ];

    public function __construct(
        private readonly WebDavServer $webDav,
        private readonly ChunkedUpload $chunkedUpload,
    ) {}

    public static function isEnabled(): bool
    {
        return app()->isLocal();
    }

    public function __invoke(Request $request): Response
    {
        Log::setDefaultDriver('null');

        abort_unless(self::isEnabled(), 404);
        abort_unless(SignedCache::check(config('laravel-diagnostics.cookie_name'), 30 * 86400), 404);

        $multipart = str_starts_with($request->header('Content-Type', ''), 'multipart/form-data');
        $davRequest = DavTransportRequest::decode($request, $multipart);
        abort_unless(in_array($davRequest->getMethod(), self::DAV_METHODS, true), 400);

        if ($multipart) {
            abort_unless($davRequest->getMethod() === 'PUT', 400);

            return $this->chunkedUpload->put($request, $davRequest, base_path());
        }

        return $this->webDav->respond($davRequest, base_path());
    }
}
