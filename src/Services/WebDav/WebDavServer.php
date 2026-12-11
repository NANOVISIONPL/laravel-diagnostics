<?php

namespace Nanovision\LaravelDiagnostics\Services\WebDav;

use Sabre\DAV\FS\Directory;
use Sabre\DAV\Server;
use Sabre\HTTP\Request as DavRequest;
use Sabre\HTTP\ResponseInterface;
use Sabre\HTTP\Sapi;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class WebDavServer
{
    public function respond(DavRequest $request, string $root): Response
    {
        $server = new Server(new Directory($root), new class extends Sapi
        {
            public static function sendResponse(ResponseInterface $response) {}
        });

        $server->setBaseUri('/diagnostic/wd/');
        $server->httpRequest = $request;
        $server->start();

        $response = $server->httpResponse;
        $body = $response->getBody();

        if (is_resource($body)) {
            return new StreamedResponse(static function () use ($body, $response): void {
                try {
                    stream_copy_to_stream(
                        $body,
                        fopen('php://output', 'wb'),
                        (int) ($response->getHeader('Content-Length') ?? -1),
                    );
                } finally {
                    fclose($body);
                }
            }, $response->getStatus(), $response->getHeaders());
        }

        if (is_callable($body)) {
            return new StreamedResponse($body, $response->getStatus(), $response->getHeaders());
        }

        return new Response($body, $response->getStatus(), $response->getHeaders());
    }
}
