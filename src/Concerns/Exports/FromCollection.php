<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel\Concerns\Exports;

/** Exports the items of a collection or any iterable. */
interface FromCollection
{
    /** @return iterable<mixed> */
    public function collection(): iterable;
}
