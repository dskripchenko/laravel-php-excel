<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel\Concerns\Exports;

use Illuminate\Contracts\Database\Query\Builder as BuilderContract;
use Illuminate\Database\Eloquent\Relations\Relation;

/** Exports the rows of a query, read in chunks so memory stays flat. Order by a unique column. */
interface FromQuery
{
    public function query(): BuilderContract|Relation;
}
