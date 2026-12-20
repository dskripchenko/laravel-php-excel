<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel;

use Dskripchenko\LaravelPhpExcel\Concerns\Imports\OnEachRow;
use Dskripchenko\LaravelPhpExcel\Concerns\Imports\SkipsOnFailure;
use Dskripchenko\LaravelPhpExcel\Concerns\Imports\ToArray;
use Dskripchenko\LaravelPhpExcel\Concerns\Imports\ToCollection;
use Dskripchenko\LaravelPhpExcel\Concerns\Imports\ToModel;
use Dskripchenko\LaravelPhpExcel\Concerns\Imports\WithBatchInserts;
use Dskripchenko\LaravelPhpExcel\Concerns\Imports\WithChunkReading;
use Dskripchenko\LaravelPhpExcel\Concerns\Imports\WithHeadingRow;
use Dskripchenko\LaravelPhpExcel\Concerns\Imports\WithMultipleSheets;
use Dskripchenko\LaravelPhpExcel\Concerns\Imports\WithStartRow;
use Dskripchenko\LaravelPhpExcel\Concerns\Imports\WithValidation;
use Dskripchenko\PhpExcel\Csv;
use Dskripchenko\PhpExcel\Xlsx\Reader;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Filesystem\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** Reads .xlsx and .csv files into an import class. */
final class Importer
{
    /** @param array<string, mixed> $config */
    public function __construct(private readonly array $config, private readonly Container $app)
    {
    }

    public function import(object $import, UploadedFile|string $source, ?string $disk = null): void
    {
        $file = $this->open($source, $disk);
        try {
            /** @var list<Failure> $failures */
            $failures = [];
            if ($import instanceof WithMultipleSheets) {
                $sheets = $this->sheetNames($file);
                foreach ($import->sheets() as $key => $target) {
                    $name = $this->match($sheets, $key, $file->isWorkbook());
                    if ($name !== null) {
                        $this->run($target, $this->readRows($file, $name), $failures);
                    }
                }
            } else {
                $this->run($import, $this->readRows($file, null), $failures);
            }
            if ($failures !== []) {
                throw new ImportValidationException($failures);
            }
        } finally {
            $file->release();
        }
    }

    /**
     * Every sheet of a file as rows: sheet name => rows. A CSV file is one sheet called "Sheet1".
     *
     * @return array<string, list<array<array-key, mixed>>>
     */
    public function toArray(UploadedFile|string $source, ?string $disk = null, ?int $headingRow = null): array
    {
        $file = $this->open($source, $disk);
        try {
            $out = [];
            foreach ($this->sheetNames($file) as $name) {
                $out[$name] = [];
                foreach ($this->shaped($this->readRows($file, $name), $headingRow) as $row) {
                    $out[$name][] = $row;
                }
            }

            return $out;
        } finally {
            $file->release();
        }
    }

    /**
     * Streams the rows of one sheet, keyed by row number.
     *
     * @return \Generator<int, array<array-key, mixed>>
     */
    public function rows(UploadedFile|string $source, string|int|null $sheet = null, ?int $headingRow = null, ?string $disk = null): \Generator
    {
        $file = $this->open($source, $disk);
        try {
            $names = $this->sheetNames($file);
            $name = $sheet === null ? ($names[0] ?? null) : $this->match($names, $sheet, $file->isWorkbook());
            if ($name === null) {
                throw new InvalidArgumentException('The file has no sheet "' . $sheet . '".');
            }
            yield from $this->shaped($this->readRows($file, $name), $headingRow);
        } finally {
            $file->release();
        }
    }

    private function open(UploadedFile|string $source, ?string $disk): Source
    {
        return Source::resolve($source, $disk, $this->app->make(Factory::class), $this->config['temp_path'] ?? null);
    }

    /** @return list<string> */
    private function sheetNames(Source $file): array
    {
        if (!$file->isWorkbook()) {
            return ['Sheet1'];
        }

        return array_map(static fn ($s): string => $s->name, Reader::open($file->path)->sheets());
    }

    /** @param list<string> $names */
    private function match(array $names, string|int $key, bool $workbook): ?string
    {
        if (!$workbook) {
            return $key === 0 || $key === 'Sheet1' || $key === $names[0] ? $names[0] : null;
        }
        if (is_int($key)) {
            return $names[$key] ?? null;
        }
        foreach ($names as $name) {
            if (strcasecmp($name, $key) === 0) {
                return $name;
            }
        }

        return null;
    }

    /** @return \Generator<int, list<mixed>> */
    private function readRows(Source $file, ?string $sheet): \Generator
    {
        if ($file->isWorkbook()) {
            yield from Reader::open($file->path)->rows($sheet);

            return;
        }
        $csv = $this->config['csv'] ?? [];
        yield from Csv\Reader::rows($file->path, null, (string) ($csv['enclosure'] ?? '"'));
    }

    /**
     * Rows keyed by their headings when a heading row is given.
     *
     * @param iterable<int, list<mixed>> $rows
     * @return \Generator<int, array<array-key, mixed>>
     */
    private function shaped(iterable $rows, ?int $headingRow): \Generator
    {
        $keys = null;
        foreach ($rows as $number => $cells) {
            if ($headingRow !== null && $number === $headingRow) {
                $keys = $this->keys($cells);
                continue;
            }
            if ($headingRow !== null && $number < $headingRow) {
                continue;
            }
            if (self::blank($cells)) {
                continue;
            }
            yield $number => $keys === null ? self::nulls($cells) : $this->assoc($keys, $cells);
        }
    }

    /**
     * @param iterable<int, list<mixed>> $rows
     * @param list<Failure> $failures
     */
    private function run(object $import, iterable $rows, array &$failures): void
    {
        $heading = $import instanceof WithHeadingRow ? $import->headingRow() : null;
        $start = $import instanceof WithStartRow ? $import->startRow() : 1;
        if ($heading !== null) {
            $start = max($start, $heading + 1);
        }
        $chunk = ($import instanceof ToCollection || $import instanceof ToArray) && $import instanceof WithChunkReading
            ? max(1, $import->chunkSize())
            : null;
        $batch = $import instanceof ToModel && $import instanceof WithBatchInserts ? max(1, $import->batchSize()) : null;

        $keys = null;
        $buffer = [];
        /** @var array<class-string<Model>, list<array<string, mixed>>> $pending */
        $pending = [];
        $pendingCount = 0;

        $flush = function () use ($import, &$buffer): void {
            if ($buffer === []) {
                return;
            }
            if ($import instanceof ToCollection) {
                $import->collection(collect($buffer));
            }
            if ($import instanceof ToArray) {
                $import->array($buffer);
            }
            $buffer = [];
        };
        $insert = function () use (&$pending, &$pendingCount): void {
            foreach ($pending as $class => $rows) {
                $columns = [];
                foreach ($rows as $row) {
                    $columns += array_fill_keys(array_keys($row), null);
                }
                (new $class())->newQuery()->insert(array_map(static fn (array $r): array => array_replace($columns, $r), $rows));
            }
            $pending = [];
            $pendingCount = 0;
        };

        foreach ($rows as $number => $cells) {
            if ($heading !== null && $number === $heading) {
                $keys = $this->keys($cells);
                continue;
            }
            if ($number < $start || self::blank($cells)) {
                continue;
            }
            $row = $keys === null ? self::nulls($cells) : $this->assoc($keys, $cells);

            if ($import instanceof WithValidation) {
                $failure = $this->validate($import, $row, $number);
                if ($failure !== null) {
                    if ($import instanceof SkipsOnFailure) {
                        $import->onFailure($failure);
                    } else {
                        $failures[] = $failure;
                    }
                    continue;
                }
            }

            if ($import instanceof OnEachRow) {
                $import->onRow($row, $number);
            }
            if ($import instanceof ToModel) {
                $made = $import->model($row);
                foreach ($made === null ? [] : (is_array($made) ? $made : [$made]) as $model) {
                    if ($batch === null) {
                        $model->save();
                        continue;
                    }
                    $pending[$model::class][] = $this->attributes($model);
                    if (++$pendingCount >= $batch) {
                        $insert();
                    }
                }
            }
            if ($import instanceof ToCollection || $import instanceof ToArray) {
                $buffer[] = $row;
                if ($chunk !== null && count($buffer) >= $chunk) {
                    $flush();
                }
            }
        }
        $flush();
        $insert();
    }

    /** @return array<string, mixed> */
    private function attributes(Model $model): array
    {
        if ($model->usesTimestamps()) {
            $now = $model->freshTimestamp();
            $created = $model->getCreatedAtColumn();
            $updated = $model->getUpdatedAtColumn();
            if ($created !== null && $model->getAttribute($created) === null) {
                $model->setAttribute($created, $now);
            }
            if ($updated !== null && $model->getAttribute($updated) === null) {
                $model->setAttribute($updated, $now);
            }
        }

        return $model->getAttributes();
    }

    /** @param array<array-key, mixed> $row */
    private function validate(WithValidation $import, array $row, int $number): ?Failure
    {
        $messages = method_exists($import, 'validationMessages') ? $import->validationMessages() : [];
        $names = method_exists($import, 'validationAttributes') ? $import->validationAttributes() : [];
        $validator = $this->app->make('validator')->make($row, $import->rules(), $messages, $names);
        if (!$validator->fails()) {
            return null;
        }

        return new Failure($number, $validator->errors()->toArray(), $row);
    }

    /**
     * @param list<mixed> $cells
     * @return array<int, ?string> Column index to the key, for headings that are not empty.
     */
    private function keys(array $cells): array
    {
        $keys = [];
        $seen = [];
        foreach ($cells as $i => $cell) {
            $text = trim((string) ($cell ?? ''));
            if ($text === '') {
                continue;
            }
            $key = ($this->config['heading_formatter'] ?? 'slug') === 'slug' ? Str::slug($text, '_') : $text;
            $key = $key === '' ? $text : $key;
            $seen[$key] = ($seen[$key] ?? 0) + 1;
            $keys[$i] = $seen[$key] > 1 ? $key . '_' . $seen[$key] : $key;
        }

        return $keys;
    }

    /**
     * @param array<int, string> $keys
     * @param list<mixed> $cells
     * @return array<array-key, mixed>
     */
    private function assoc(array $keys, array $cells): array
    {
        $row = [];
        foreach ($keys as $i => $key) {
            $value = $cells[$i] ?? null;
            $row[$key] = $value === '' ? null : $value;
        }

        return $row;
    }

    /**
     * @param list<mixed> $cells
     * @return list<mixed>
     */
    private static function nulls(array $cells): array
    {
        return array_map(static fn ($v) => $v === '' ? null : $v, $cells);
    }

    /** @param list<mixed> $cells */
    private static function blank(array $cells): bool
    {
        foreach ($cells as $cell) {
            if ($cell !== null && (!is_string($cell) || trim($cell) !== '')) {
                return false;
            }
        }

        return true;
    }
}
