<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel\Tests;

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
use Dskripchenko\LaravelPhpExcel\Facades\Excel;
use Dskripchenko\LaravelPhpExcel\Failure;
use Dskripchenko\LaravelPhpExcel\Importable;
use Dskripchenko\LaravelPhpExcel\ImportValidationException;
use Dskripchenko\LaravelPhpExcel\Tests\Support\Person;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

final class ImportTest extends TestCase
{
    private function sample(): string
    {
        return $this->workbook(['People' => [
            ['Full Name', 'E-mail', 'Age'],
            ['Ann', 'ann@example.com', 31],
            [null, null, null],
            ['Bob', 'bob@example.com', 42],
        ]]);
    }

    public function testCollectionGetsRowsKeyedByHeadings(): void
    {
        $import = new class implements ToCollection, WithHeadingRow {
            /** @var list<array<array-key, mixed>> */
            public array $rows = [];

            public function collection(Collection $rows): void
            {
                $this->rows = $rows->all();
            }

            public function headingRow(): int
            {
                return 1;
            }
        };

        Excel::import($import, $this->sample());

        self::assertSame([
            ['full_name' => 'Ann', 'e_mail' => 'ann@example.com', 'age' => 31],
            ['full_name' => 'Bob', 'e_mail' => 'bob@example.com', 'age' => 42],
        ], $import->rows);
    }

    public function testWithoutHeadingsRowsAreLists(): void
    {
        $import = new class implements ToArray {
            /** @var list<array<array-key, mixed>> */
            public array $rows = [];

            public function array(array $rows): void
            {
                $this->rows = $rows;
            }
        };

        Excel::import($import, $this->sample());

        self::assertSame(['Full Name', 'E-mail', 'Age'], $import->rows[0]);
        self::assertCount(3, $import->rows);
    }

    public function testOnEachRowGetsRowNumbers(): void
    {
        $import = new class implements OnEachRow, WithHeadingRow {
            /** @var array<int, mixed> */
            public array $seen = [];

            public function onRow(array $row, int $number): void
            {
                $this->seen[$number] = $row['full_name'];
            }

            public function headingRow(): int
            {
                return 1;
            }
        };

        Excel::import($import, $this->sample());

        self::assertSame([2 => 'Ann', 4 => 'Bob'], $import->seen);
    }

    public function testStartRow(): void
    {
        $import = new class implements OnEachRow, WithStartRow {
            /** @var list<int> */
            public array $numbers = [];

            public function onRow(array $row, int $number): void
            {
                $this->numbers[] = $number;
            }

            public function startRow(): int
            {
                return 3;
            }
        };

        Excel::import($import, $this->sample());

        self::assertSame([4], $import->numbers);
    }

    public function testChunkReading(): void
    {
        $rows = [['n']];
        for ($i = 1; $i <= 10; $i++) {
            $rows[] = [$i];
        }
        $import = new class implements ToArray, WithHeadingRow, WithChunkReading {
            /** @var list<int> */
            public array $sizes = [];

            public function array(array $rows): void
            {
                $this->sizes[] = count($rows);
            }

            public function headingRow(): int
            {
                return 1;
            }

            public function chunkSize(): int
            {
                return 4;
            }
        };

        Excel::import($import, $this->workbook(['S' => $rows]));

        self::assertSame([4, 4, 2], $import->sizes);
    }

    public function testModelsAreSaved(): void
    {
        $import = new class implements ToModel, WithHeadingRow {
            public function model(array $row): Model
            {
                return new Person(['name' => $row['full_name'], 'email' => $row['e_mail'], 'age' => $row['age']]);
            }

            public function headingRow(): int
            {
                return 1;
            }
        };

        Excel::import($import, $this->sample());

        self::assertSame(['Ann', 'Bob'], Person::orderBy('id')->pluck('name')->all());
    }

    public function testBatchInsertsSetTimestamps(): void
    {
        $import = new class implements ToModel, WithHeadingRow, WithBatchInserts {
            public function model(array $row): Model
            {
                return new Person(['name' => $row['full_name'], 'age' => $row['age']]);
            }

            public function headingRow(): int
            {
                return 1;
            }

            public function batchSize(): int
            {
                return 1;
            }
        };

        Excel::import($import, $this->sample());

        self::assertSame(2, Person::count());
        self::assertNotNull(Person::first()?->created_at);
    }

    public function testFailedRowsAreReportedAfterTheValidOnesAreRead(): void
    {
        $import = new class implements ToModel, WithHeadingRow, WithValidation {
            public function model(array $row): Model
            {
                return new Person(['name' => $row['name'], 'age' => $row['age']]);
            }

            public function headingRow(): int
            {
                return 1;
            }

            public function rules(): array
            {
                return ['name' => 'required', 'age' => 'required|integer|min:18'];
            }
        };
        $file = $this->workbook(['S' => [['Name', 'Age'], ['Ann', 30], ['Kid', 9], [null, 40], ['Bob', 'x']]]);

        try {
            Excel::import($import, $file);
            self::fail('Expected a validation failure.');
        } catch (ImportValidationException $e) {
            self::assertSame([3, 4, 5], array_map(static fn (Failure $f): int => $f->row, $e->failures()));
            self::assertArrayHasKey('age', $e->failures()[0]->errors);
            self::assertArrayHasKey('name', $e->failures()[1]->errors);
        }

        self::assertSame(['Ann'], Person::pluck('name')->all());
    }

    public function testFailuresCanBeHandledOneByOne(): void
    {
        $import = new class implements OnEachRow, WithHeadingRow, WithValidation, SkipsOnFailure {
            public int $good = 0;
            /** @var list<int> */
            public array $bad = [];

            public function onRow(array $row, int $number): void
            {
                $this->good++;
            }

            public function headingRow(): int
            {
                return 1;
            }

            public function rules(): array
            {
                return ['age' => 'integer'];
            }

            public function onFailure(Failure ...$failures): void
            {
                foreach ($failures as $f) {
                    $this->bad[] = $f->row;
                }
            }
        };

        Excel::import($import, $this->workbook(['S' => [['Age'], [1], ['x'], [3]]]));

        self::assertSame(2, $import->good);
        self::assertSame([3], $import->bad);
    }

    public function testSheetsAreMatchedByNameAndPosition(): void
    {
        $collect = static fn (): object => new class implements ToArray {
            /** @var list<array<array-key, mixed>> */
            public array $rows = [];

            public function array(array $rows): void
            {
                $this->rows = $rows;
            }
        };
        $a = $collect();
        $b = $collect();
        $missing = $collect();
        $import = new class ($a, $b, $missing) implements WithMultipleSheets {
            public function __construct(private readonly object $a, private readonly object $b, private readonly object $missing)
            {
            }

            public function sheets(): array
            {
                return ['second' => $this->b, 0 => $this->a, 'Nope' => $this->missing];
            }
        };

        Excel::import($import, $this->workbook(['First' => [[1]], 'Second' => [[2]]]));

        self::assertSame([[1]], $a->rows);
        self::assertSame([[2]], $b->rows);
        self::assertSame([], $missing->rows);
    }

    public function testCsvFiles(): void
    {
        $path = $this->tempFile('.csv');
        file_put_contents($path, "Name;Note\r\nAnn;\r\nBob;hi\r\n");
        $import = new class implements ToCollection, WithHeadingRow {
            /** @var list<array<array-key, mixed>> */
            public array $rows = [];

            public function collection(Collection $rows): void
            {
                $this->rows = $rows->all();
            }

            public function headingRow(): int
            {
                return 1;
            }
        };

        Excel::import($import, $path);

        self::assertSame([['name' => 'Ann', 'note' => null], ['name' => 'Bob', 'note' => 'hi']], $import->rows);
    }

    public function testToArrayReadsEverySheet(): void
    {
        $file = $this->workbook(['A' => [['h'], [1]], 'B' => [['x', 'y'], [2, 3]]]);

        self::assertSame(['A' => [['h'], [1]], 'B' => [['x', 'y'], [2, 3]]], Excel::toArray($file));
        self::assertSame(['A' => [['h' => 1]], 'B' => [['x' => 2, 'y' => 3]]], Excel::toArray($file, null, 1));
    }

    public function testRowsAreStreamed(): void
    {
        $file = $this->workbook(['A' => [['id'], [1], [2]], 'B' => [['z']]]);

        self::assertSame([2 => ['id' => 1], 3 => ['id' => 2]], iterator_to_array(Excel::rows($file, null, 1)));
        self::assertSame([1 => ['z']], iterator_to_array(Excel::rows($file, 'B')));
    }

    public function testUploadedFilesAndDisks(): void
    {
        $file = $this->workbook(['A' => [['id'], [7]]]);
        $upload = new UploadedFile($file, 'data.xlsx', null, null, true);
        Storage::disk('exports')->put('in/data.xlsx', (string) file_get_contents($file));

        self::assertSame([2 => ['id' => 7]], iterator_to_array(Excel::rows($upload, null, 1)));
        self::assertSame([2 => ['id' => 7]], iterator_to_array(Excel::rows('in/data.xlsx', null, 1, 'exports')));
    }

    public function testImportableTrait(): void
    {
        $import = new class implements OnEachRow {
            use Importable;

            public int $count = 0;

            public function onRow(array $row, int $number): void
            {
                $this->count++;
            }
        };

        $import->import($this->sample());

        self::assertSame(3, $import->count);
    }

    public function testMissingFile(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Excel::toArray('/no/such/file.xlsx');
    }
}
