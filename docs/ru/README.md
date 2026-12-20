# dskripchenko/laravel-php-excel

> 🌐 [English](../../README.md) · [Deutsch](../de/README.md) · **Русский** · [中文](../zh/README.md)

[![Tests](https://img.shields.io/github/actions/workflow/status/dskripchenko/laravel-php-excel/tests.yml?branch=main&label=tests&logo=github)](https://github.com/dskripchenko/laravel-php-excel/actions/workflows/tests.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](../../LICENSE)
[![PHP](https://img.shields.io/badge/PHP-8.2%2B-purple.svg)](https://www.php.net)
[![Laravel](https://img.shields.io/badge/Laravel-11%20%7C%2012%20%7C%2013-red.svg)](https://laravel.com)

Адаптер Laravel для [`dskripchenko/php-excel`](https://github.com/dskripchenko/php-excel). Выгружайте запросы, коллекции и генераторы в `.xlsx`, `.csv` или PDF: скачиванием, на диск или через очередь. Загружайте файлы в модели, коллекции и колбэки с валидацией Laravel. Строки идут потоком в обе стороны, поэтому память не растёт с размером файла.

## Установка

```bash
composer require dskripchenko/laravel-php-excel
```

Сервис-провайдер и фасад `Excel` подключаются автоматически. Чтобы изменить настройки по умолчанию:

```bash
php artisan vendor:publish --tag=php-excel-config
```

> Пакет ещё не выпущен, как и php-excel. Пока их нет в Packagist, добавьте в `composer.json` оба репозитория: `{"type": "vcs", "url": "https://github.com/dskripchenko/laravel-php-excel"}` и `{"type": "vcs", "url": "https://github.com/dskripchenko/php-excel"}`, а затем запросите `dev-main`.

## Выгрузка

Выгрузка — это класс, который говорит, откуда берутся строки, и при желании как выглядит лист. Выберите один источник:

| Интерфейс | Строки берутся из |
|---|---|
| `FromQuery` | запроса, читается частями (сортируйте по уникальному столбцу) |
| `FromCollection` | коллекции или любого итерируемого |
| `FromArray` | массива |
| `FromGenerator` | генератора, в памяти не накапливается |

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
        return ['ID', 'Имя', 'Зарегистрирован'];
    }

    public function map(mixed $user): array
    {
        return [$user->id, $user->name, $user->created_at];   // даты становятся настоящими датами Excel
    }
}
```

Отдайте, сохраните или поставьте в очередь:

```php
use Dskripchenko\LaravelPhpExcel\Facades\Excel;

return Excel::download(new UsersExport, 'users.xlsx');      // уходит потоком по мере записи
return (new UsersExport)->download('users.csv');           // тип определяется по расширению

Excel::store(new UsersExport, 'reports/users.xlsx', 's3');  // возвращает bool
Excel::queue(new UsersExport, 'reports/users.xlsx', 's3');  // запишет задание в очереди
$bytes = Excel::raw(new UsersExport);                       // только для небольших выгрузок
```

Выгрузка в очереди сериализуется, поэтому это должен быть именованный класс со свойствами, которые можно сериализовать (модели сериализуются по ключу).

Типы: `xlsx`, `csv` и `pdf`. В CSV один лист; по умолчанию добавляется BOM и включена защита от инъекции формул (см. настройки). PDF строится печатью php-excel и требует `dskripchenko/php-pdf` (а для кириллицы и греческого ещё `dskripchenko/php-pdf-fonts-liberation`).

В ячейках могут быть строки, числа, булевы значения, даты, перечисления с значением (пишется значение), объекты `Stringable`, массивы и `Arrayable` (в виде JSON). Всё из php-excel, например `Formula`, `Hyperlink` или `Cell`, передаётся как есть.

### Оформление листа

| Интерфейс | Что делает |
|---|---|
| `WithHeadings` | пишет строку заголовков (полужирную, по умолчанию закреплённую) |
| `WithHeadingStyle` | задаёт стиль строки заголовков |
| `WithAutoFilter` | добавляет кнопки фильтра в строку заголовков |
| `WithTitle` | называет лист (недопустимые символы заменяются, не более 31 символа, повторы получают номер) |
| `WithColumnWidths` | `['A' => 30]` |
| `WithColumnFormats` | `['C' => '#,##0.00']` |
| `WithMultipleSheets` | `sheets()` возвращает выгрузку для каждого листа |
| `WithSheetOptions` | получает `SheetOptions` php-excel: закрепление областей, масштаб, параметры страницы |
| `WithAfterSheet` | получает `SheetWriter` php-excel: объединения, условные форматы, проверка данных |
| `WithProperties` | свойства документа |
| `WithChunkSize` | сколько строк читать из запроса за раз |

## Загрузка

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
(new UsersImport)->import('imports/users.xlsx', 'local');    // путь на диске
```

Файлом может быть загруженный файл, путь или путь на диске. Файл `.xlsx` определяется по содержимому, всё остальное читается как CSV (разделитель и кодировка угадываются). Полностью пустые строки пропускаются, пустая ячейка — это `null`.

| Интерфейс | Что делает |
|---|---|
| `ToModel` | `model(array $row)` возвращает модель, несколько или null; они сохраняются |
| `ToCollection` | `collection(Collection $rows)` |
| `ToArray` | `array(array $rows)` |
| `OnEachRow` | `onRow(array $row, int $number)`; самый дешёвый способ прочитать большой файл |
| `WithHeadingRow` | строки приходят с ключами из заголовков (`slug` или обычный текст, см. настройки) |
| `WithStartRow` | с какой строки начинаются данные |
| `WithChunkReading` | `ToCollection` и `ToArray` получают части, а не весь файл |
| `WithBatchInserts` | `ToModel` вставляет пачками: один запрос на пачку, метки времени ставятся, события моделей не срабатывают |
| `WithValidation` | правила Laravel для каждой строки; при желании добавьте `validationMessages()` или `validationAttributes()` |
| `SkipsOnFailure` | получает строки с ошибками и не прерывает загрузку |
| `WithMultipleSheets` | своя загрузка для каждого листа по имени или позиции; листа, которого нет в файле, пропускаются |

Без `SkipsOnFailure` строки, не прошедшие проверку, не обрабатываются, остальной файл обрабатывается, а в конце выбрасывается `ImportValidationException` со всеми `Failure` (номер строки, сообщения по атрибутам, значения). Если нужно всё или ничего, оберните загрузку в транзакцию.

Чтобы читать без класса загрузки:

```php
$sheets = Excel::toArray('data.xlsx');                    // ['Sheet1' => [[...], ...], ...], весь файл в памяти
$sheets = Excel::toArray('data.xlsx', headingRow: 1);     // строки с ключами из заголовков

foreach (Excel::rows('data.xlsx', 'Sales', headingRow: 1) as $number => $row) {
    // потоком; $number — номер строки в файле
}
```

## Настройки

`config/php-excel.php`: каталог временных файлов, размер порции запроса, закрепление заголовков, превращение заголовков в ключи (`slug` или `none`), параметры CSV (разделитель, BOM, защита формул) и бумага для PDF.

## Разработка

```bash
composer install
composer test
```

## Лицензия

[MIT](../../LICENSE)
