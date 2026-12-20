# dskripchenko/laravel-php-excel

> 🌐 **English** · [Deutsch](docs/de/README.md) · [Русский](docs/ru/README.md) · [中文](docs/zh/README.md)

[![Tests](https://img.shields.io/github/actions/workflow/status/dskripchenko/laravel-php-excel/tests.yml?branch=main&label=tests&logo=github)](https://github.com/dskripchenko/laravel-php-excel/actions/workflows/tests.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)
[![PHP](https://img.shields.io/badge/PHP-8.2%2B-purple.svg)](https://www.php.net)
[![Laravel](https://img.shields.io/badge/Laravel-11%20%7C%2012%20%7C%2013-red.svg)](https://laravel.com)

Laravel adapter for [`dskripchenko/php-excel`](https://github.com/dskripchenko/php-excel). Export queries, collections and generators to `.xlsx`, `.csv` or PDF as a download, to a disk or on a queue, and import files into models, collections and callbacks with Laravel validation. Rows are streamed in both directions, so memory stays flat whatever the file size.

## Installation

```bash
composer require dskripchenko/laravel-php-excel
```

The service provider and the `Excel` facade register through package discovery. To change the defaults:

```bash
php artisan vendor:publish --tag=php-excel-config
```

> The package is not released yet, and neither is php-excel. Until they are on Packagist, add both repositories to your `composer.json`: `{"type": "vcs", "url": "https://github.com/dskripchenko/laravel-php-excel"}` and `{"type": "vcs", "url": "https://github.com/dskripchenko/php-excel"}`, then require `dev-main`.

## Exports

An export is a class that says where the rows come from and, optionally, how the sheet looks. Pick one source:

| Concern | The rows come from |
|---|---|
| `FromQuery` | a query, read in chunks (order by a unique column) |
| `FromCollection` | a collection or any iterable |
| `FromArray` | an array |
| `FromGenerator` | a generator, never held in memory |

```php
use Dskripchenko\LaravelPhpExcel\Concerns\Exports\{FromQuery, WithHeadings, WithMapping};
use Dskripchenko\LaravelPhpExcel\Exportable;

class UsersExport implements FromQuery, WithHeadings, WithMapping
{
    use Exportable;

    public function query()
    {
        return User::query()->orderBy('id');
    }

    public function headings(): array
    {
        return ['ID', 'Name', 'Registered'];
    }

    public function map(mixed $user): array
    {
        return [$user->id, $user->name, $user->created_at];   // dates become real Excel dates
    }
}
```

Send it, store it or queue it:

```php
use Dskripchenko\LaravelPhpExcel\Facades\Excel;

return Excel::download(new UsersExport, 'users.xlsx');      // streamed as it is written
return (new UsersExport)->download('users.csv');           // the type follows the extension

Excel::store(new UsersExport, 'reports/users.xlsx', 's3');  // returns bool
Excel::queue(new UsersExport, 'reports/users.xlsx', 's3');  // a queued job writes it
$bytes = Excel::raw(new UsersExport);                       // small exports only
```

A queued export is serialized, so it has to be a named class whose properties can be serialized (models serialize by key).

Types are `xlsx`, `csv` and `pdf`. A CSV file holds one sheet, with a BOM and formula-injection protection on by default (see the config). PDF goes through php-excel's printer and needs `dskripchenko/php-pdf` (and `dskripchenko/php-pdf-fonts-liberation` for Cyrillic and Greek).

Cells can be strings, numbers, booleans, dates, backed enums (their value), `Stringable` objects, and arrays or `Arrayable` objects (as JSON). Anything from php-excel, such as `Formula`, `Hyperlink` or `Cell`, passes through.

### Shaping the sheet

| Concern | Does |
|---|---|
| `WithHeadings` | writes a heading row (bold, frozen by default) |
| `WithHeadingStyle` | styles the heading row |
| `WithAutoFilter` | adds filter buttons to the heading row |
| `WithTitle` | names the sheet (invalid characters are replaced, 31 characters at most, duplicates get a number) |
| `WithColumnWidths` | `['A' => 30]` |
| `WithColumnFormats` | `['C' => '#,##0.00']` |
| `WithMultipleSheets` | `sheets()` returns an export per sheet |
| `WithSheetOptions` | gets the php-excel `SheetOptions`: freeze panes, zoom, page setup |
| `WithAfterSheet` | gets the php-excel `SheetWriter`: merges, conditional formats, validation |
| `WithProperties` | document properties |
| `WithChunkSize` | rows read from a query at a time |

## Imports

```php
use Dskripchenko\LaravelPhpExcel\Concerns\Imports\{ToModel, WithBatchInserts, WithHeadingRow, WithValidation};
use Dskripchenko\LaravelPhpExcel\Importable;

class UsersImport implements ToModel, WithHeadingRow, WithBatchInserts, WithValidation
{
    use Importable;

    public function model(array $row): User
    {
        return new User(['name' => $row['name'], 'email' => $row['e_mail']]);   // "E-mail" -> e_mail
    }

    public function headingRow(): int { return 1; }
    public function batchSize(): int { return 500; }

    public function rules(): array
    {
        return ['name' => 'required', 'e_mail' => 'required|email'];
    }
}

Excel::import(new UsersImport, $request->file('users'));
(new UsersImport)->import('imports/users.xlsx', 'local');    // a path on a disk
```

The file can be an upload, a path or a path on a disk. An `.xlsx` file is recognised by its content; anything else is read as CSV (delimiter and encoding are guessed). Rows that are entirely empty are skipped, and an empty cell is `null`.

| Concern | Does |
|---|---|
| `ToModel` | `model(array $row)` returns a model, several, or null; they are saved |
| `ToCollection` | `collection(Collection $rows)` |
| `ToArray` | `array(array $rows)` |
| `OnEachRow` | `onRow(array $row, int $number)`; the cheapest way to read a large file |
| `WithHeadingRow` | rows come keyed by the headings (`slug` or the plain text, see the config) |
| `WithStartRow` | where the data starts |
| `WithChunkReading` | `ToCollection` and `ToArray` get chunks, not the whole file |
| `WithBatchInserts` | `ToModel` inserts in batches: one query per batch, timestamps set, model events not fired |
| `WithValidation` | Laravel rules per row; add `validationMessages()` or `validationAttributes()` if you like |
| `SkipsOnFailure` | gets the rows that failed and lets the import go on |
| `WithMultipleSheets` | an import per sheet, keyed by name or position; a sheet the file lacks is skipped |

Without `SkipsOnFailure`, rows that fail validation are not processed, the rest of the file is, and an `ImportValidationException` with every `Failure` (row number, messages by attribute, values) is thrown at the end. Wrap the import in a transaction if you want all or nothing.

To read without writing an import class:

```php
$sheets = Excel::toArray('data.xlsx');                    // ['Sheet1' => [[...], ...], ...], whole file in memory
$sheets = Excel::toArray('data.xlsx', headingRow: 1);     // rows keyed by the headings

foreach (Excel::rows('data.xlsx', 'Sales', headingRow: 1) as $number => $row) {
    // streamed; $number is the row number in the file
}
```

## Configuration

`config/php-excel.php`: the temp directory for large files, the query chunk size, whether headings are frozen, how headings become keys (`slug` or `none`), CSV options (delimiter, BOM, formula protection) and the PDF paper.

## Development

```bash
composer install
composer test
```

## License

[MIT](LICENSE)
