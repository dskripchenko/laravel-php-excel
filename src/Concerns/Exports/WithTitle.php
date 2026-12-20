<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel\Concerns\Exports;

/** Names the sheet. */
interface WithTitle
{
    public function title(): string;
}
