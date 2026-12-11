<?php

namespace Nanovision\LaravelDiagnostics\Services\WebDav;

use Nanovision\LaravelDiagnostics\Support\TempDir;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Pion\Laravel\ChunkUpload\Config\FileConfig;
use Pion\Laravel\ChunkUpload\Handler\DropZoneUploadHandler;
use Pion\Laravel\ChunkUpload\Receiver\FileReceiver;
use Pion\Laravel\ChunkUpload\Storage\ChunkStorage;
use RuntimeException;
use Sabre\HTTP\Request as DavRequest;
use Symfony\Component\HttpFoundation\Response;

final class ChunkedUpload
{
    private const CHUNK_SIZE = 1024 * 1024;

    private const RECEIPT_TTL_SECONDS = 3 * 60 * 60;

    public function __construct(private readonly TempDir $tempDir, private readonly WebDavServer $webDav) {}

    public function put(Request $request, DavRequest $davRequest, string $root): Response
    {
        $validation = Validator::make($request->all(), [
            'file' => ['required', 'file', 'max:1024'],
            'dzuuid' => ['required', 'uuid:4'],
            'dzchunkindex' => ['required', 'integer', 'min:0'],
            'dztotalfilesize' => ['required', 'integer', 'min:1', 'max:' . PHP_INT_MAX],
            'dzchunksize' => ['required', 'integer', 'in:' . self::CHUNK_SIZE],
            'dztotalchunkcount' => ['required', 'integer', 'min:1'],
            'dzchunkbyteoffset' => ['required', 'integer', 'min:0'],
        ]);
        abort_if($validation->fails(), 422, $validation->errors()->first());

        $data = $validation->validated();
        $id = strtolower($data['dzuuid']);
        $size = (int) $data['dztotalfilesize'];
        $index = (int) $data['dzchunkindex'];
        $count = intdiv($size - 1, self::CHUNK_SIZE) + 1;
        abort_unless($index < $count && (int) $data['dztotalchunkcount'] === $count, 422);

        $offset = $index * self::CHUNK_SIZE;
        $expectedLength = min(self::CHUNK_SIZE, $size - $offset);
        abort_unless(
            (int) $data['dzchunkbyteoffset'] === $offset && $request->file('file')->getSize() === $expectedLength,
            422,
        );

        $key = 'webdav:transfer:' . $id;
        $metadata = [
            'uri' => $davRequest->getUrl(),
            'size' => $size,
            'filename' => $request->file('file')->getClientOriginalName(),
        ];

        return Cache::store('file')->lock($key . ':lock', 300)->block(
            5,
            function () use ($request, $davRequest, $root, $id, $size, $key, $metadata): Response {
                $cache = Cache::store('file');
                $transfer = $cache->get($key);

                abort_if($transfer !== null && $transfer['metadata'] !== $metadata, 409);
                if (isset($transfer['response'])) {
                    return new Response(...$transfer['response']);
                }

                $cache->put($key, ['metadata' => $metadata], self::RECEIPT_TTL_SECONDS);
                $request->merge(['dzuuid' => $id]);
                $directory = $this->tempDir->forTransfer($id);
                $fileConfig = new class extends FileConfig
                {
                    public function chunksStorageDirectory(): string
                    {
                        return 'parts';
                    }

                    public function chunkUseSessionForName(): bool
                    {
                        return false;
                    }

                    public function chunkUseBrowserInfoForName(): bool
                    {
                        return false;
                    }
                };
                $disk = Storage::build(['driver' => 'local', 'root' => $directory, 'throw' => true]);
                $storage = new ChunkStorage($disk, $fileConfig);
                $receiver = new FileReceiver('file', $request, DropZoneUploadHandler::class, $storage, $fileConfig);

                try {
                    $upload = $receiver->receive();
                    if (! $upload || ! $upload->isFinished()) {
                        return new Response('', 202);
                    }

                    $file = $upload->getFile();
                    abort_unless($file->getSize() === $size, 422);

                    $body = fopen($file->getPathname(), 'rb');
                    if ($body === false) {
                        throw new RuntimeException('Cannot open the assembled upload.');
                    }

                    try {
                        $davRequest->removeHeader('Transfer-Encoding');
                        $davRequest->setHeader('Content-Length', (string) $size);
                        $davRequest->setBody($body);
                        $response = $this->webDav->respond($davRequest, $root);
                    } finally {
                        fclose($body);
                    }
                } catch (\Throwable $exception) {
                    $cache->forget($key);
                    $this->tempDir->remove($directory);

                    throw $exception;
                }

                $cache->put($key, [
                    'metadata' => $metadata,
                    'response' => [$response->getContent(), $response->getStatusCode(), $response->headers->all()],
                ], self::RECEIPT_TTL_SECONDS);
                $this->tempDir->remove($directory);

                return $response;
            },
        );
    }
}
