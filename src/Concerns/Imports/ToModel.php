<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel\Concerns\Imports;

use Illuminate\Database\Eloquent\Model;

/** Turns each row into one model or several; the importer saves them. */
interface ToModel
{
    /**
     * @param array<array-key, mixed> $row
     * @return Model|list<Model>|null
     */
    public function model(array $row): Model|array|null;
}
