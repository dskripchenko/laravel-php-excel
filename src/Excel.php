<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel;

use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Filesystem\Factory;
use Illuminate\Foundation\Bus\PendingDispatch;
use Illuminate\Http\UploadedFile;
use RuntimeException;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Exports to downloads, disks and queues, and reads files back.
 *
 *     Excel::download(new UsersExport, 'users.xlsx');
 *     Excel::import(new UsersImport, $request->file('users'));
 */
final class Excel
{
    private const CONTENT_TYPES = [
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'csv' => 'text/csv; charset=UTF-8',
        'pdf' => 'application/pdf',
    ];

    public function __construct(
        private readonly Exporter $exporter,
        private readonly Importer $importer,
        private readonly Container $app,
    ) {
    }

    /**
     * Sends the file as it is written; nothing is held in memory or on disk, except for PDF, which is built in a temp file first.
     *
     * @param array<string, string> $headers
     */
    public function download(object $export, string $name, ?string $type = null, array $headers = []): StreamedResponse
    {
        $type = $this->exporter->type($type, $name);
        $exporter = $this->exporter;

        $response = new StreamedResponse(static function () use ($exporter, $export, $type): void {
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                throw new RuntimeException('Cannot open the output.');
            }
            try {
                $exporter->write($export, $type, $out);
            } finally {
                fclose($out);
            }
        });
        $response->headers->set('Content-Type', self::CONTENT_TYPES[$type]);
        $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition(
            HeaderUtils::DISPOSITION_ATTACHMENT,
            $name,
            (string) preg_replace('/[^\x20-\x7E]+|[%\/\\\\]/u', '_', $name),
        ));
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('X-Accel-Buffering', 'no');
        foreach ($headers as $key => $value) {
            $response->headers->set($key, $value);
        }

        return $response;
    }

    /** Writes the file to a disk (the default disk when none is given). */
    public function store(object $export, string $path, ?string $disk = null, ?string $type = null): bool
    {
        $type = $this->exporter->type($type, $path);
        $temp = $this->exporter->tempFile();
        try {
            $file = fopen($temp, 'w+b');
            if ($file === false) {
                throw new RuntimeException('Cannot write to the temp directory.');
            }
            try {
                $this->exporter->write($export, $type, $file);
                rewind($file);

                return (bool) $this->app->make(Factory::class)->disk($disk)->writeStream($path, $file);
            } finally {
                fclose($file);
            }
        } finally {
            @unlink($temp);
        }
    }

    /** The file as a string; fine for small exports. */
    public function raw(object $export, string $type = 'xlsx'): string
    {
        $type = $this->exporter->type($type, '');
        $memory = fopen('php://temp', 'w+b');
        if ($memory === false) {
            throw new RuntimeException('Cannot open a memory stream.');
        }
        try {
            $this->exporter->write($export, $type, $memory);
            rewind($memory);

            return (string) stream_get_contents($memory);
        } finally {
            fclose($memory);
        }
    }

    /** Writes the file to a disk on a queue worker. */
    public function queue(object $export, string $path, ?string $disk = null, ?string $type = null): PendingDispatch
    {
        $this->exporter->type($type, $path);

        return QueuedExport::dispatch($export, $path, $disk, $type);
    }

    /** Reads a file into an import class. */
    public function import(object $import, UploadedFile|string $source, ?string $disk = null): void
    {
        $this->importer->import($import, $source, $disk);
    }

    /**
     * Every sheet of a file as arrays, by sheet name; the whole file is held in memory.
     *
     * @return array<string, list<array<array-key, mixed>>>
     */
    public function toArray(UploadedFile|string $source, ?string $disk = null, ?int $headingRow = null): array
    {
        return $this->importer->toArray($source, $disk, $headingRow);
    }

    /**
     * Streams the rows of one sheet, keyed by row number; the first sheet when none is named.
     *
     * @return \Generator<int, array<array-key, mixed>>
     */
    public function rows(UploadedFile|string $source, string|int|null $sheet = null, ?int $headingRow = null, ?string $disk = null): \Generator
    {
        return $this->importer->rows($source, $sheet, $headingRow, $disk);
    }
}
