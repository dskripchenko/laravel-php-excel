<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel\Concerns\Imports;

/** Validates every row with Laravel rules. Keys are the headings with WithHeadingRow, otherwise column positions from 0. */
interface WithValidation
{
    /** @return array<string, mixed> */
    public function rules(): array;
}
