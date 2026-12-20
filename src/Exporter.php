<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel;

use BackedEnum;
use DateTimeInterface;
use Dskripchenko\LaravelPhpExcel\Concerns\Exports\FromArray;
use Dskripchenko\LaravelPhpExcel\Concerns\Exports\FromCollection;
use Dskripchenko\LaravelPhpExcel\Concerns\Exports\FromGenerator;
use Dskripchenko\LaravelPhpExcel\Concerns\Exports\FromQuery;
use Dskripchenko\LaravelPhpExcel\Concerns\Exports\WithAfterSheet;
use Dskripchenko\LaravelPhpExcel\Concerns\Exports\WithAutoFilter;
use Dskripchenko\LaravelPhpExcel\Concerns\Exports\WithChunkSize;
use Dskripchenko\LaravelPhpExcel\Concerns\Exports\WithColumnFormats;
use Dskripchenko\LaravelPhpExcel\Concerns\Exports\WithColumnWidths;
use Dskripchenko\LaravelPhpExcel\Concerns\Exports\WithHeadings;
use Dskripchenko\LaravelPhpExcel\Concerns\Exports\WithHeadingStyle;
use Dskripchenko\LaravelPhpExcel\Concerns\Exports\WithMapping;
use Dskripchenko\LaravelPhpExcel\Concerns\Exports\WithMultipleSheets;
use Dskripchenko\LaravelPhpExcel\Concerns\Exports\WithProperties;
use Dskripchenko\LaravelPhpExcel\Concerns\Exports\WithSheetOptions;
use Dskripchenko\LaravelPhpExcel\Concerns\Exports\WithTitle;
use Dskripchenko\PhpExcel\Csv;
use Dskripchenko\PhpExcel\Pdf\Printer;
use Dskripchenko\PhpExcel\Style\Style;
use Dskripchenko\PhpExcel\Xlsx\SheetOptions;
use Dskripchenko\PhpExcel\Xlsx\Writer;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Relations\Relation;
use InvalidArgumentException;
use RuntimeException;
use Stringable;
use UnitEnum;

/** Writes an export class to a stream as .xlsx, .csv or .pdf. */
final class Exporter
{
    public const TYPES = ['xlsx', 'csv', 'pdf'];

    /** @param array<string, mixed> $config */
    public function __construct(private readonly array $config = [])
    {
    }

    /** The type from the one given, or else the file name's extension; .xlsx when there is neither. */
    public function type(?string $type, string $name): string
    {
        $type = strtolower($type ?? pathinfo($name, PATHINFO_EXTENSION));
        $type = $type === '' ? 'xlsx' : $type;
        if (!in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException("Cannot export as \"{$type}\"; use " . implode(', ', self::TYPES) . '.');
        }

        return $type;
    }

    /** @param resource $stream A stream the caller owns; it is left open. */
    public function write(object $export, string $type, $stream): void
    {
        match ($type) {
            'xlsx' => $this->xlsx($export, $stream),
            'csv' => $this->csv($export, $stream),
            'pdf' => $this->pdf($export, $stream),
            default => throw new InvalidArgumentException("Cannot export as \"{$type}\"."),
        };
    }

    /** @param resource $stream */
    private function xlsx(object $export, $stream): void
    {
        $book = Writer::toStream($stream);
        if ($export instanceof WithProperties) {
            $book->properties($export->properties());
        }

        $used = [];
        foreach ($this->sheets($export) as $i => $sheet) {
            $this->sheet($book, $sheet, $i + 1, $used);
        }
        $book->close();
    }

    /** @param resource $stream */
    private function csv(object $export, $stream): void
    {
        $sheets = $this->sheets($export);
        if (count($sheets) > 1) {
            throw new InvalidArgumentException('A CSV file holds one sheet; this export has ' . count($sheets) . '.');
        }
        $options = $this->config['csv'] ?? [];
        $csv = Csv\Writer::toStream($stream, new Csv\CsvOptions(
            delimiter: (string) ($options['delimiter'] ?? ','),
            enclosure: (string) ($options['enclosure'] ?? '"'),
            bom: (bool) ($options['bom'] ?? true),
            escapeFormulas: (bool) ($options['escape_formulas'] ?? true),
        ));
        $sheet = $sheets[0];
        if ($sheet instanceof WithHeadings) {
            $csv->addRow($sheet->headings());
        }
        foreach ($this->rows($sheet) as $row) {
            $csv->addRow($row);
        }
        $csv->close();
    }

    /** @param resource $stream */
    private function pdf(object $export, $stream): void
    {
        if (!class_exists(Printer::class) || !class_exists(\Dskripchenko\PhpPdf\Document::class)) {
            throw new RuntimeException('Exporting to PDF needs dskripchenko/php-pdf: composer require dskripchenko/php-pdf');
        }
        $temp = $this->tempFile();
        try {
            $file = fopen($temp, 'wb');
            if ($file === false) {
                throw new RuntimeException('Cannot write to the temp directory.');
            }
            try {
                $this->xlsx($export, $file);
            } finally {
                fclose($file);
            }
            Printer::open($temp)
                ->defaultPaper((string) ($this->config['pdf']['paper'] ?? 'A4'))
                ->toStream($stream);
        } finally {
            @unlink($temp);
        }
    }

    public function tempFile(): string
    {
        $dir = $this->config['temp_path'] ?? null;
        $dir = is_string($dir) && $dir !== '' ? $dir : sys_get_temp_dir();
        $path = tempnam($dir, 'pxl');
        if ($path === false) {
            throw new RuntimeException("Cannot create a temp file in \"{$dir}\".");
        }

        return $path;
    }

    /** @return list<object> */
    private function sheets(object $export): array
    {
        if (!$export instanceof WithMultipleSheets) {
            return [$export];
        }
        $sheets = array_values($export->sheets());
        if ($sheets === []) {
            throw new InvalidArgumentException('WithMultipleSheets returned no sheets.');
        }

        return $sheets;
    }

    /** @param array<string, true> $used */
    private function sheet(Writer $book, object $export, int $number, array &$used): void
    {
        $options = SheetOptions::new();

        $widths = $export instanceof WithColumnWidths ? $export->columnWidths() : [];
        $formats = $export instanceof WithColumnFormats ? $export->columnFormats() : [];
        foreach (array_unique([...array_keys($widths), ...array_keys($formats)]) as $column) {
            $options = $options->column(
                (string) $column,
                isset($widths[$column]) ? (float) $widths[$column] : null,
                isset($formats[$column]) ? Style::new()->format($formats[$column]) : null,
            );
        }

        $headings = $export instanceof WithHeadings ? array_values($export->headings()) : [];
        if ($headings !== [] && ($this->config['freeze_headings'] ?? true)) {
            $options = $options->freeze(1);
        }
        if ($export instanceof WithSheetOptions) {
            $options = $export->sheetOptions($options);
        }

        $sheet = $book->addSheet($this->name($export, $number, $used), $options);
        if ($headings !== []) {
            $sheet->addRow($headings, $export instanceof WithHeadingStyle ? $export->headingStyle() : Style::new()->bold());
            if ($export instanceof WithAutoFilter) {
                $sheet->autoFilter();
            }
        }
        $sheet->addRows($this->rows($export));
        if ($export instanceof WithAfterSheet) {
            $export->afterSheet($sheet);
        }
    }

    /** @param array<string, true> $used */
    private function name(object $export, int $number, array &$used): string
    {
        $name = $export instanceof WithTitle ? $export->title() : 'Sheet' . $number;
        $name = trim((string) preg_replace('/[\\\\\/?*\[\]:\x00-\x1F]/u', '_', $name), "' ");
        $name = mb_substr($name === '' ? 'Sheet' . $number : $name, 0, 31);

        $candidate = $name;
        for ($i = 2; isset($used[mb_strtolower($candidate)]); $i++) {
            $suffix = ' (' . $i . ')';
            $candidate = mb_substr($name, 0, 31 - mb_strlen($suffix)) . $suffix;
        }
        $used[mb_strtolower($candidate)] = true;

        return $candidate;
    }

    /** @return \Generator<int, list<mixed>> */
    private function rows(object $export): \Generator
    {
        $source = match (true) {
            $export instanceof FromQuery => $this->query($export),
            $export instanceof FromCollection => $export->collection(),
            $export instanceof FromArray => $export->array(),
            $export instanceof FromGenerator => $export->generator(),
            default => throw new InvalidArgumentException(get_debug_type($export) . ' needs one of FromQuery, FromCollection, FromArray or FromGenerator.'),
        };

        foreach ($source as $item) {
            yield $this->cells($export instanceof WithMapping ? $export->map($item) : $item);
        }
    }

    /** @return iterable<mixed> */
    private function query(FromQuery $export): iterable
    {
        $query = $export->query();
        $size = $export instanceof WithChunkSize ? $export->chunkSize() : (int) ($this->config['chunk_size'] ?? 1000);
        $size = max(1, $size);
        if ($query instanceof Relation) {
            $query = $query->getQuery();
        }
        $base = method_exists($query, 'getQuery') ? $query->getQuery() : $query;

        return empty($base->orders) && empty($base->unionOrders)
            ? $query->lazyById($size)
            : $query->lazy($size);
    }

    /** @return list<mixed> */
    private function cells(mixed $row): array
    {
        if ($row instanceof Arrayable) {
            $row = $row->toArray();
        } elseif (is_object($row) && !$row instanceof \Traversable) {
            $row = (array) $row;
        } elseif ($row instanceof \Traversable) {
            $row = iterator_to_array($row, false);
        }
        if (!is_array($row)) {
            $row = [$row];
        }

        return array_map($this->cell(...), array_values($row));
    }

    private function cell(mixed $value): mixed
    {
        return match (true) {
            $value === null || is_scalar($value) || $value instanceof DateTimeInterface => $value,
            $value instanceof BackedEnum => $value->value,
            $value instanceof UnitEnum => $value->name,
            is_object($value) && str_starts_with($value::class, 'Dskripchenko\\PhpExcel\\') => $value,
            $value instanceof Stringable => (string) $value,
            $value instanceof Arrayable => json_encode($value->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: null,
            is_array($value) || is_object($value) => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: null,
            default => throw new InvalidArgumentException('A cell cannot hold a ' . get_debug_type($value) . '.'),
        };
    }
}
