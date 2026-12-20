<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Writes an export to a disk on a queue worker. */
final class QueuedExport implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        private readonly object $export,
        private readonly string $path,
        private readonly ?string $disk = null,
        private readonly ?string $type = null,
    ) {
    }

    public function handle(Excel $excel): void
    {
        $excel->store($this->export, $this->path, $this->disk, $this->type);
    }
}
