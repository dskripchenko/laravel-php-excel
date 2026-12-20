<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel\Concerns\Exports;

use Dskripchenko\PhpExcel\Style\Style;

/** Styles the heading row; without it headings are bold. */
interface WithHeadingStyle
{
    public function headingStyle(): Style;
}
