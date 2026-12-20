<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel\Concerns\Imports;

/** Hands rows to ToCollection and ToArray in chunks of this many. */
interface WithChunkReading
{
    public function chunkSize(): int;
}
