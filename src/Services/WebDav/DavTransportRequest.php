<?php

namespace Nanovision\LaravelDiagnostics\Services\WebDav;

use Illuminate\Http\Request;
use Sabre\HTTP\Request as DavRequest;

final class DavTransportRequest
{
    private const MAX_METADATA_LENGTH = 65536;

    public static function decode(Request $request, bool $multipart): DavRequest
    {
        if ($multipart) {
            $body = null;
            $json = $request->input('webdav');
        } else {
            $body = $request->getContent(true);
            $json = fgets($body, self::MAX_METADATA_LENGTH + 1);
            abort_unless(is_string($json) && str_ends_with($json, "\n"), 400);
        }

        abort_unless(is_string($json) && strlen($json) <= self::MAX_METADATA_LENGTH, 400);
        $metadata = json_decode($json, true);
        $method = $metadata['method'] ?? null;
        $uri = $metadata['uri'] ?? null;
        $headers = $metadata['headers'] ?? null;
        abort_unless(is_string($method) && is_string($uri) && is_array($headers), 400);

        $path = parse_url($uri, PHP_URL_PATH);
        abort_unless(str_starts_with($uri, '/diagnostic/wd') && is_string($path), 400);
        abort_unless($path === '/diagnostic/wd' || str_starts_with($path, '/diagnostic/wd/'), 400);
        abort_if(strpbrk($uri, "\r\n\0") !== false || str_contains($uri, '#'), 400);
        if ($path === '/diagnostic/wd') {
            $uri = '/diagnostic/wd/' . substr($uri, strlen($path));
        }

        foreach ($headers as $name => $values) {
            abort_unless(is_string($name) && preg_match("/\A[!#$%&'*+.^_`|~0-9A-Za-z-]+\z/", $name), 400);
            foreach ((array) $values as $value) {
                abort_unless(is_string($value) && strpbrk($value, "\r\n\0") === false, 400);
            }
        }

        return new DavRequest($method, $uri, $headers, $body);
    }
}
