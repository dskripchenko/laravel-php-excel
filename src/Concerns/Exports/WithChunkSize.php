<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel\Concerns\Exports;

/** Sets how many rows a query export reads at a time; the default comes from the config. */
interface WithChunkSize
{
    public function chunkSize(): int;
}
