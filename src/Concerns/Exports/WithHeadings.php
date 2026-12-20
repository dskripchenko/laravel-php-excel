<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel\Concerns\Exports;

/** Writes a heading row before the data. */
interface WithHeadings
{
    /** @return list<string> */
    public function headings(): array;
}
