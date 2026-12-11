<?php

namespace Nanovision\LaravelDiagnostics\Support;

use Illuminate\Support\Facades\File;
use RuntimeException;

final class TempDir
{
    /** @param list<string>|null $roots */
    public function __construct(private readonly ?array $roots = null) {}

    public function forTransfer(string $id): string
    {
        $name = 'transfer-' . hash('sha256', base_path() . "\0" . $id);
        $paths = array_map(
            static fn (string $root): string => $root . DIRECTORY_SEPARATOR . $name,
            $this->roots ?? [sys_get_temp_dir(), storage_path('framework')],
        );

        foreach ($paths as $path) {
            if (is_dir($path) && ! is_link($path)) {
                return $path;
            }
        }

        foreach ($paths as $path) {
            if (@mkdir($path, 0700)) {
                if (is_writable($path)) {
                    return $path;
                }

                @rmdir($path);
            }
        }

        throw new RuntimeException('Cannot create a temporary transfer directory.');
    }

    public function remove(string $path): void
    {
        File::deleteDirectory($path);
    }
}
