<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel\Concerns\Exports;

/** Exports rows from a generator or any iterable, without holding them all. */
interface FromGenerator
{
    /** @return iterable<mixed> */
    public function generator(): iterable;
}
