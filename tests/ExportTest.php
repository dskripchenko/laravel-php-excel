<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel\Tests;

use Dskripchenko\LaravelPhpExcel\Concerns\Exports\FromArray;
use Dskripchenko\LaravelPhpExcel\Concerns\Exports\FromCollection;
use Dskripchenko\LaravelPhpExcel\Concerns\Exports\FromGenerator;
use Dskripchenko\LaravelPhpExcel\Concerns\Exports\FromQuery;
use Dskripchenko\LaravelPhpExcel\Concerns\Exports\WithChunkSize;
use Dskripchenko\LaravelPhpExcel\Concerns\Exports\WithColumnFormats;
use Dskripchenko\LaravelPhpExcel\Concerns\Exports\WithHeadings;
use Dskripchenko\LaravelPhpExcel\Concerns\Exports\WithMapping;
use Dskripchenko\LaravelPhpExcel\Concerns\Exports\WithMultipleSheets;
use Dskripchenko\LaravelPhpExcel\Concerns\Exports\WithTitle;
use Dskripchenko\LaravelPhpExcel\Exportable;
use Dskripchenko\LaravelPhpExcel\Facades\Excel;
use Dskripchenko\LaravelPhpExcel\QueuedExport;
use Dskripchenko\LaravelPhpExcel\Tests\Support\ArrayExport;
use Dskripchenko\LaravelPhpExcel\Tests\Support\Person;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

enum Level: string
{
    case High = 'high';
}

final class ExportTest extends TestCase
{
    private function people(int $n = 5): void
    {
        for ($i = 1; $i <= $n; $i++) {
            Person::create(['name' => "Person {$i}", 'email' => "p{$i}@example.com", 'age' => 20 + $i]);
        }
    }

    public function testArrayExportWithHeadings(): void
    {
        $export = new class implements FromArray, WithHeadings {
            public function array(): array
            {
                return [['Ann', 31], ['Bob', 42]];
            }

            public function headings(): array
            {
                return ['Name', 'Age'];
            }
        };

        $rows = $this->readXlsx(Excel::raw($export));

        self::assertSame(['Name', 'Age'], $rows[1]);
        self::assertSame(['Ann', 31], $rows[2]);
        self::assertSame(['Bob', 42], $rows[3]);
    }

    public function testQueryIsReadInChunks(): void
    {
        $this->people(7);
        $export = new class implements FromQuery, WithMapping, WithChunkSize {
            public function query(): \Illuminate\Contracts\Database\Query\Builder
            {
                return Person::query();
            }

            public function map(mixed $row): array
            {
                return [$row->id, $row->name];
            }

            public function chunkSize(): int
            {
                return 3;
            }
        };

        $rows = $this->readXlsx(Excel::raw($export));

        self::assertCount(7, $rows);
        self::assertSame([7, 'Person 7'], $rows[7]);
    }

    public function testQueryWithAnOrderKeepsIt(): void
    {
        $this->people(3);
        $export = new class implements FromQuery {
            public function query(): \Illuminate\Contracts\Database\Query\Builder
            {
                return Person::query()->orderByDesc('id');
            }
        };

        $rows = $this->readXlsx(Excel::raw($export));

        self::assertSame(3, $rows[1][0]);
        self::assertSame(1, $rows[3][0]);
    }

    public function testModelsWithoutMappingExportTheirAttributes(): void
    {
        $this->people(1);
        $export = new class implements FromCollection {
            public function collection(): iterable
            {
                return Person::all(['id', 'name']);
            }
        };

        self::assertSame([1 => [1, 'Person 1']], $this->readXlsx(Excel::raw($export)));
    }

    public function testGeneratorsAreStreamed(): void
    {
        $export = new class implements FromGenerator {
            public function generator(): iterable
            {
                foreach (range(1, 1000) as $i) {
                    yield [$i, $i * 2];
                }
            }
        };

        $rows = $this->readXlsx(Excel::raw($export));

        self::assertCount(1000, $rows);
        self::assertSame([1000, 2000], $rows[1000]);
    }

    public function testCellValuesAreNormalised(): void
    {
        $export = new class implements FromArray {
            public function array(): array
            {
                return [[Level::High, ['a' => 1], new \DateTimeImmutable('2026-03-01'), true, null, new class () implements \Stringable {
                    public function __toString(): string
                    {
                        return 'text';
                    }
                }]];
            }
        };

        $row = $this->readXlsx(Excel::raw($export))[1];

        self::assertSame('high', $row[0]);
        self::assertSame('{"a":1}', $row[1]);
        self::assertEquals(new \DateTimeImmutable('2026-03-01 00:00:00 UTC'), $row[2]);
        self::assertTrue($row[3]);
        self::assertSame('text', $row[5]);
    }

    public function testSheetsGetTitlesAndSafeNames(): void
    {
        $sheet = static fn (string $title): object => new class ($title) implements FromArray, WithTitle {
            public function __construct(private readonly string $title)
            {
            }

            public function array(): array
            {
                return [[1]];
            }

            public function title(): string
            {
                return $this->title;
            }
        };
        $export = new class ([$sheet('Q1/Q2: totals'), $sheet('Same'), $sheet('same'), $sheet(str_repeat('x', 40))]) implements WithMultipleSheets {
            /** @param list<object> $sheets */
            public function __construct(private readonly array $sheets)
            {
            }

            public function sheets(): array
            {
                return $this->sheets;
            }
        };

        $names = $this->sheetNames(Excel::raw($export));

        self::assertSame(['Q1_Q2_ totals', 'Same', 'same (2)', str_repeat('x', 31)], $names);
    }

    public function testColumnFormatsAreApplied(): void
    {
        $export = new class implements FromArray, WithColumnFormats {
            public function array(): array
            {
                return [[1234.5]];
            }

            public function columnFormats(): array
            {
                return ['A' => '#,##0.00'];
            }
        };

        $path = $this->tempFile('.xlsx');
        file_put_contents($path, Excel::raw($export));
        $zip = new \ZipArchive();
        $zip->open($path);

        self::assertStringContainsString('numFmtId="4"', (string) $zip->getFromName('xl/styles.xml'));
        self::assertMatchesRegularExpression('/<c r="A1" s="1"/', (string) $zip->getFromName('xl/worksheets/sheet1.xml'));
    }

    public function testCsv(): void
    {
        $export = new class implements FromArray, WithHeadings {
            public function array(): array
            {
                return [['Ann, A.', '=1+1'], ['Bob', 2]];
            }

            public function headings(): array
            {
                return ['Name', 'Value'];
            }
        };

        $csv = Excel::raw($export, 'csv');

        self::assertStringStartsWith("\xEF\xBB\xBF", $csv);
        self::assertStringContainsString("Name,Value\r\n\"Ann, A.\",'=1+1\r\nBob,2", $csv);
    }

    public function testCsvHoldsOneSheet(): void
    {
        $one = new class implements FromArray {
            public function array(): array
            {
                return [[1]];
            }
        };
        $export = new class ([$one, $one]) implements WithMultipleSheets {
            /** @param list<object> $sheets */
            public function __construct(private readonly array $sheets)
            {
            }

            public function sheets(): array
            {
                return $this->sheets;
            }
        };

        $this->expectException(InvalidArgumentException::class);
        Excel::raw($export, 'csv');
    }

    public function testPdf(): void
    {
        $export = new class implements FromArray, WithHeadings {
            public function array(): array
            {
                return [['Привет', 12.5]];
            }

            public function headings(): array
            {
                return ['Name', 'Value'];
            }
        };

        self::assertStringStartsWith('%PDF-', Excel::raw($export, 'pdf'));
    }

    public function testUnknownTypeIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Excel::raw(new class implements FromArray {
            public function array(): array
            {
                return [];
            }
        }, 'ods');
    }

    public function testExportNeedsASource(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Excel::raw(new class () {
        });
    }

    public function testStoreWritesToADisk(): void
    {
        $export = new class implements FromArray {
            public function array(): array
            {
                return [['stored']];
            }
        };

        self::assertTrue(Excel::store($export, 'out/report.xlsx', 'exports'));

        $bytes = Storage::disk('exports')->get('out/report.xlsx');
        self::assertSame([1 => ['stored']], $this->readXlsx((string) $bytes));
    }

    public function testDownloadStreamsTheFile(): void
    {
        $export = new class implements FromArray {
            public function array(): array
            {
                return [['download']];
            }
        };

        $response = Excel::download($export, 'Отчёт 2026.xlsx');
        ob_start();
        $response->sendContent();
        $body = (string) ob_get_clean();

        self::assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        self::assertStringContainsString("utf-8''", strtolower((string) $response->headers->get('Content-Disposition')));
        self::assertStringContainsString('spreadsheetml.sheet', (string) $response->headers->get('Content-Type'));
        self::assertSame([1 => ['download']], $this->readXlsx($body));
    }

    public function testDownloadChoosesTheTypeFromTheName(): void
    {
        $export = new class implements FromArray {
            public function array(): array
            {
                return [['a']];
            }
        };

        $response = Excel::download($export, 'data.csv');
        ob_start();
        $response->sendContent();
        $body = (string) ob_get_clean();

        self::assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        self::assertStringContainsString('a', $body);
    }

    public function testExportableTrait(): void
    {
        $export = new class implements FromArray {
            use Exportable;

            public function array(): array
            {
                return [['trait']];
            }
        };

        self::assertSame([1 => ['trait']], $this->readXlsx($export->raw()));
        self::assertTrue($export->store('trait.xlsx', 'exports'));
    }

    public function testQueueWritesInTheBackground(): void
    {
        Queue::fake();
        $export = new class implements FromArray {
            public function array(): array
            {
                return [['queued']];
            }
        };

        Excel::queue($export, 'queued.xlsx', 'exports');

        Queue::assertPushed(QueuedExport::class);
    }

    public function testQueuedExportRuns(): void
    {
        $export = new ArrayExport([['ran']]);

        Excel::queue($export, 'ran.xlsx', 'exports');

        self::assertSame([1 => ['ran']], $this->readXlsx((string) Storage::disk('exports')->get('ran.xlsx')));
    }
}
