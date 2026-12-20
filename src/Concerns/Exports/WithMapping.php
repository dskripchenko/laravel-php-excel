<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel\Concerns\Exports;

/** Turns each item into the cells of its row. */
interface WithMapping
{
    /** @return array<array-key, mixed> */
    public function map(mixed $row): array;
}
