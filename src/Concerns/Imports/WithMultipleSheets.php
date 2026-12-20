<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel\Concerns\Imports;

/** Reads several sheets, each with its own import, keyed by sheet name or 0-based position. */
interface WithMultipleSheets
{
    /** @return array<string|int, object> */
    public function sheets(): array;
}
