<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel;

use Illuminate\Contracts\Filesystem\Factory;
use Illuminate\Http\UploadedFile;
use InvalidArgumentException;
use RuntimeException;

/**
 * A file to read: an upload, a local path or a file on a disk. A file from a
 * disk is copied to a temp file, which release() removes.
 *
 * @internal
 */
final class Source
{
    private function __construct(public readonly string $path, private readonly ?string $temp = null)
    {
    }

    public static function resolve(UploadedFile|string $source, ?string $disk, Factory $files, ?string $tempDir): self
    {
        if ($source instanceof UploadedFile) {
            $path = $source->getRealPath();
            if ($path === false || !is_file($path)) {
                throw new InvalidArgumentException('The uploaded file is not readable.');
            }

            return new self($path);
        }
        if ($disk === null) {
            if (!is_file($source) || !is_readable($source)) {
                throw new InvalidArgumentException("\"{$source}\" is not a readable file.");
            }

            return new self($source);
        }

        $stream = $files->disk($disk)->readStream($source);
        if (!is_resource($stream)) {
            throw new InvalidArgumentException("\"{$source}\" is not on the \"{$disk}\" disk.");
        }
        $temp = tempnam($tempDir !== null && $tempDir !== '' ? $tempDir : sys_get_temp_dir(), 'pxi');
        $out = $temp === false ? false : fopen($temp, 'wb');
        if ($temp === false || $out === false) {
            fclose($stream);
            throw new RuntimeException('Cannot create a temp file.');
        }
        try {
            stream_copy_to_stream($stream, $out);
        } finally {
            fclose($stream);
            fclose($out);
        }

        return new self($temp, $temp);
    }

    /** An .xlsx file is a zip archive; anything else is read as CSV. */
    public function isWorkbook(): bool
    {
        $h = fopen($this->path, 'rb');
        if ($h === false) {
            return false;
        }
        $magic = fread($h, 4);
        fclose($h);

        return $magic === "PK\x03\x04";
    }

    public function release(): void
    {
        if ($this->temp !== null) {
            @unlink($this->temp);
        }
    }
}
