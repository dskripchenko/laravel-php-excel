<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel\Concerns\Imports;

/** Inserts the models of ToModel in batches of this many, in one query each, instead of saving them one at a time. Timestamps are set; model events do not fire. */
interface WithBatchInserts
{
    public function batchSize(): int;
}
