<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel\Concerns\Imports;

/** Starts reading at this row, from 1. */
interface WithStartRow
{
    public function startRow(): int;
}
