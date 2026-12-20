<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel\Concerns\Exports;

/** Splits a workbook into sheets; each item is an export of its own. */
interface WithMultipleSheets
{
    /** @return list<object> */
    public function sheets(): array;
}
