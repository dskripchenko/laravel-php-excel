<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel\Concerns\Imports;

/** Treats a row as the headings, and gives every later row as an array keyed by them. */
interface WithHeadingRow
{
    /** The number of the heading row, from 1. */
    public function headingRow(): int;
}
