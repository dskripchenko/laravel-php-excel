<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel\Concerns\Exports;

use Dskripchenko\PhpExcel\Xlsx\SheetOptions;

/** Adjusts the sheet options before the sheet is written: freeze panes, zoom, page setup and the rest of what php-excel offers. */
interface WithSheetOptions
{
    public function sheetOptions(SheetOptions $options): SheetOptions;
}
