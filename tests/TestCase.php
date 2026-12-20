<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel\Tests;

use Dskripchenko\LaravelPhpExcel\ExcelServiceProvider;
use Dskripchenko\LaravelPhpExcel\Facades\Excel;
use Dskripchenko\PhpExcel\Xlsx\Reader;
use Dskripchenko\PhpExcel\Xlsx\Writer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    /** @var list<string> */
    private array $temp = [];

    protected function getPackageProviders($app): array
    {
        return [ExcelServiceProvider::class];
    }

    protected function getPackageAliases($app): array
    {
        return ['Excel' => Excel::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        $app['config']->set('queue.default', 'sync');
        $app['config']->set('filesystems.disks.exports', ['driver' => 'local', 'root' => sys_get_temp_dir() . '/lpe-' . getmypid()]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('people', static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('email')->nullable();
            $table->integer('age')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        foreach ($this->temp as $file) {
            @unlink($file);
        }
        $root = sys_get_temp_dir() . '/lpe-' . getmypid();
        if (is_dir($root)) {
            foreach (glob($root . '/*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($root);
        }
        parent::tearDown();
    }

    protected function tempFile(string $suffix = ''): string
    {
        $path = tempnam(sys_get_temp_dir(), 'lpet') ?: throw new \RuntimeException('temp');
        $this->temp[] = $path;
        if ($suffix !== '') {
            rename($path, $path . $suffix);
            $this->temp[] = $path . $suffix;

            return $path . $suffix;
        }

        return $path;
    }

    /** Builds an .xlsx file from sheet name => rows and returns its path. @param array<string, list<list<mixed>>> $sheets */
    protected function workbook(array $sheets): string
    {
        $path = $this->tempFile('.xlsx');
        $book = Writer::toFile($path);
        foreach ($sheets as $name => $rows) {
            $sheet = $book->addSheet((string) $name);
            foreach ($rows as $row) {
                $sheet->addRow($row);
            }
        }
        $book->close();

        return $path;
    }

    /** The rows of a sheet of an .xlsx string, as php-excel's reader gives them. @return array<int, list<mixed>> */
    protected function readXlsx(string $bytes, string|int|null $sheet = null): array
    {
        $path = $this->tempFile('.xlsx');
        file_put_contents($path, $bytes);

        return iterator_to_array(Reader::open($path)->rows($sheet));
    }

    /** @return list<string> */
    protected function sheetNames(string $bytes): array
    {
        $path = $this->tempFile('.xlsx');
        file_put_contents($path, $bytes);

        return array_map(static fn ($s): string => $s->name, Reader::open($path)->sheets());
    }
}
