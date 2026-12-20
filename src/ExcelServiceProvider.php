<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel;

use Illuminate\Support\ServiceProvider;

final class ExcelServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/php-excel.php', 'php-excel');

        $this->app->singleton(Excel::class, static fn ($app): Excel => new Excel(
            new Exporter($app['config']->get('php-excel', [])),
            new Importer($app['config']->get('php-excel', []), $app),
            $app,
        ));
        $this->app->alias(Excel::class, 'php-excel');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__ . '/../config/php-excel.php' => $this->app->configPath('php-excel.php')], 'php-excel-config');
        }
    }
}
