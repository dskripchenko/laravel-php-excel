<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel\Concerns\Imports;

/** Receives the rows as an array, all at once or in chunks with WithChunkReading. */
interface ToArray
{
    /** @param list<array<array-key, mixed>> $rows */
    public function array(array $rows): void;
}
