<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel\Tests\Support;

use Illuminate\Database\Eloquent\Model;

final class Person extends Model
{
    protected $table = 'people';
    protected $guarded = [];
}
