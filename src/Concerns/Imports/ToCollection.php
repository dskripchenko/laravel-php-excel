<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel\Concerns\Imports;

use Illuminate\Support\Collection;

/** Receives the rows as a collection, all at once or in chunks with WithChunkReading. */
interface ToCollection
{
    /** @param Collection<int, array<array-key, mixed>> $rows */
    public function collection(Collection $rows): void;
}
