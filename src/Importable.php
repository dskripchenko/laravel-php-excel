<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel;

use Illuminate\Http\UploadedFile;

/** Adds import() to an import class. */
trait Importable
{
    public function import(UploadedFile|string $source, ?string $disk = null): static
    {
        app(Excel::class)->import($this, $source, $disk);

        return $this;
    }
}
