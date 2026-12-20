<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel\Concerns\Exports;

/** Sets number formats for whole columns, keyed by column letter, such as ['C' => '#,##0.00']. */
interface WithColumnFormats
{
    /** @return array<string, string> */
    public function columnFormats(): array;
}
