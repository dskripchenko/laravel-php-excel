<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel;

use Illuminate\Foundation\Bus\PendingDispatch;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Adds download(), store(), raw() and queue() to an export class. */
trait Exportable
{
    /** @param array<string, string> $headers */
    public function download(string $name, ?string $type = null, array $headers = []): StreamedResponse
    {
        return app(Excel::class)->download($this, $name, $type, $headers);
    }

    public function store(string $path, ?string $disk = null, ?string $type = null): bool
    {
        return app(Excel::class)->store($this, $path, $disk, $type);
    }

    public function raw(string $type = 'xlsx'): string
    {
        return app(Excel::class)->raw($this, $type);
    }

    public function queue(string $path, ?string $disk = null, ?string $type = null): PendingDispatch
    {
        return app(Excel::class)->queue($this, $path, $disk, $type);
    }
}
