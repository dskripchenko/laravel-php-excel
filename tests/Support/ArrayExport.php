<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel\Tests\Support;

use Dskripchenko\LaravelPhpExcel\Concerns\Exports\FromArray;

/** A named export, because queued jobs are serialized and an anonymous class cannot be. */
final class ArrayExport implements FromArray
{
    /** @param list<list<mixed>> $rows */
    public function __construct(private readonly array $rows)
    {
    }

    public function array(): array
    {
        return $this->rows;
    }
}
