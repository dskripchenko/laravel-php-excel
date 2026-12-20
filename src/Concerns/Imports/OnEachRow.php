<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel\Concerns\Imports;

/** Receives every row as it is read; the cheapest way to read a big file. */
interface OnEachRow
{
    /** @param array<array-key, mixed> $row */
    public function onRow(array $row, int $number): void;
}
