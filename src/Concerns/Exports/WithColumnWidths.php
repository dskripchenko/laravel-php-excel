<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel\Concerns\Exports;

/** Sets column widths in characters, keyed by column letter. */
interface WithColumnWidths
{
    /** @return array<string, float|int> */
    public function columnWidths(): array;
}
