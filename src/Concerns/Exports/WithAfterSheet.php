<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel\Concerns\Exports;

use Dskripchenko\PhpExcel\Xlsx\SheetWriter;

/** Called when the rows are written, to add merges, conditional formats, validation or links. */
interface WithAfterSheet
{
    public function afterSheet(SheetWriter $sheet): void;
}
