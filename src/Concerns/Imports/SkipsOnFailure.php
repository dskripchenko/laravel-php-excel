<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel\Concerns\Imports;

use Dskripchenko\LaravelPhpExcel\Failure;

/** Receives the rows that fail validation and lets the import go on. Without it a failure ends the import with an ImportValidationException once the file is read. */
interface SkipsOnFailure
{
    public function onFailure(Failure ...$failures): void;
}
