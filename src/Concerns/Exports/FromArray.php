<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel\Concerns\Exports;

/** Exports an array of rows. */
interface FromArray
{
    /** @return array<array-key, mixed> */
    public function array(): array;
}
