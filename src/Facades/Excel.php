<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel\Facades;

use Dskripchenko\LaravelPhpExcel\Excel as Manager;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \Symfony\Component\HttpFoundation\StreamedResponse download(object $export, string $name, ?string $type = null, array $headers = [])
 * @method static bool store(object $export, string $path, ?string $disk = null, ?string $type = null)
 * @method static string raw(object $export, string $type = 'xlsx')
 * @method static \Illuminate\Foundation\Bus\PendingDispatch queue(object $export, string $path, ?string $disk = null, ?string $type = null)
 * @method static void import(object $import, \Illuminate\Http\UploadedFile|string $source, ?string $disk = null)
 * @method static array toArray(\Illuminate\Http\UploadedFile|string $source, ?string $disk = null, ?int $headingRow = null)
 * @method static \Generator rows(\Illuminate\Http\UploadedFile|string $source, string|int|null $sheet = null, ?int $headingRow = null, ?string $disk = null)
 *
 * @see Manager
 */
final class Excel extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return Manager::class;
    }
}
