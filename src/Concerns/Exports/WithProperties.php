<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel\Concerns\Exports;

use Dskripchenko\PhpExcel\Xlsx\DocumentProperties;

/** Sets the document properties: title, author and so on. */
interface WithProperties
{
    public function properties(): DocumentProperties;
}
