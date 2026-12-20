# dskripchenko/laravel-php-excel

> 🌐 [English](../../README.md) · [Deutsch](../de/README.md) · [Русский](../ru/README.md) · **中文**

[![Tests](https://img.shields.io/github/actions/workflow/status/dskripchenko/laravel-php-excel/tests.yml?branch=main&label=tests&logo=github)](https://github.com/dskripchenko/laravel-php-excel/actions/workflows/tests.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](../../LICENSE)
[![PHP](https://img.shields.io/badge/PHP-8.2%2B-purple.svg)](https://www.php.net)
[![Laravel](https://img.shields.io/badge/Laravel-11%20%7C%2012%20%7C%2013-red.svg)](https://laravel.com)

[`dskripchenko/php-excel`](https://github.com/dskripchenko/php-excel) 的 Laravel 适配器。可将查询、集合和生成器导出为 `.xlsx`、`.csv` 或 PDF（下载、写入磁盘或通过队列），并用 Laravel 验证将文件导入模型、集合和回调。两个方向都按流处理行，因此无论文件多大，内存都保持平稳。

## 安装

```bash
composer require dskripchenko/laravel-php-excel
```

服务提供者和 `Excel` 门面通过包自动发现注册。要修改默认设置：

```bash
php artisan vendor:publish --tag=php-excel-config
```

> 本包尚未发布，php-excel 也是。在它们进入 Packagist 之前，请把两个仓库都加入您的 `composer.json`：`{"type": "vcs", "url": "https://github.com/dskripchenko/laravel-php-excel"}` 和 `{"type": "vcs", "url": "https://github.com/dskripchenko/php-excel"}`，然后要求 `dev-main`。

## 导出

导出是一个类，说明行从哪里来，还可以说明工作表的外观。选择一个数据源：

| 接口 | 行来自 |
|---|---|
| `FromQuery` | 查询，分块读取（请按唯一列排序） |
| `FromCollection` | 集合或任意可迭代对象 |
| `FromArray` | 数组 |
| `FromGenerator` | 生成器，不会整体驻留内存 |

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
        return ['ID', '姓名', '注册时间'];
    }

    public function map(mixed $user): array
    {
        return [$user->id, $user->name, $user->created_at];   // 日期会成为真正的 Excel 日期
    }
}
```

发送、保存或放入队列：

```php
use Dskripchenko\LaravelPhpExcel\Facades\Excel;

return Excel::download(new UsersExport, 'users.xlsx');      // 边写边以流方式发送
return (new UsersExport)->download('users.csv');           // 类型由扩展名决定

Excel::store(new UsersExport, 'reports/users.xlsx', 's3');  // 返回 bool
Excel::queue(new UsersExport, 'reports/users.xlsx', 's3');  // 由队列任务写入
$bytes = Excel::raw(new UsersExport);                       // 仅适用于小型导出
```

队列中的导出会被序列化，因此必须是具名类，且属性可序列化（模型按主键序列化）。

类型为 `xlsx`、`csv` 和 `pdf`。CSV 文件只含一个工作表，默认带 BOM 并启用公式注入防护（见配置）。PDF 通过 php-excel 的打印功能生成，需要 `dskripchenko/php-pdf`（西里尔和希腊文字还需要 `dskripchenko/php-pdf-fonts-liberation`）。

单元格可以是字符串、数字、布尔值、日期、带值枚举（写入其值）、`Stringable` 对象，以及数组和 `Arrayable`（以 JSON 写入）。php-excel 的 `Formula`、`Hyperlink`、`Cell` 等会原样传递。

### 设置工作表

| 接口 | 作用 |
|---|---|
| `WithHeadings` | 写入标题行（加粗，默认冻结） |
| `WithHeadingStyle` | 设置标题行样式 |
| `WithAutoFilter` | 为标题行添加筛选按钮 |
| `WithTitle` | 命名工作表（无效字符会被替换，最多 31 个字符，重名会加编号） |
| `WithColumnWidths` | `['A' => 30]` |
| `WithColumnFormats` | `['C' => '#,##0.00']` |
| `WithMultipleSheets` | `sheets()` 为每个工作表返回一个导出 |
| `WithSheetOptions` | 获得 php-excel 的 `SheetOptions`：冻结窗格、缩放、页面设置 |
| `WithAfterSheet` | 获得 php-excel 的 `SheetWriter`：合并、条件格式、数据验证 |
| `WithProperties` | 文档属性 |
| `WithChunkSize` | 每次从查询读取的行数 |

## 导入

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
(new UsersImport)->import('imports/users.xlsx', 'local');    // 磁盘上的路径
```

文件可以是上传文件、路径或磁盘上的路径。`.xlsx` 文件按内容识别，其余按 CSV 读取（自动猜测分隔符和编码）。完全空白的行会被跳过，空单元格为 `null`。

| 接口 | 作用 |
|---|---|
| `ToModel` | `model(array $row)` 返回一个模型、多个模型或 null；它们会被保存 |
| `ToCollection` | `collection(Collection $rows)` |
| `ToArray` | `array(array $rows)` |
| `OnEachRow` | `onRow(array $row, int $number)`；读取大文件最省资源的方式 |
| `WithHeadingRow` | 行以标题为键（`slug` 或原文，见配置） |
| `WithStartRow` | 数据从哪一行开始 |
| `WithChunkReading` | `ToCollection` 和 `ToArray` 分块接收，而不是整个文件 |
| `WithBatchInserts` | `ToModel` 批量插入：每批一条查询，会设置时间戳，不触发模型事件 |
| `WithValidation` | 对每行应用 Laravel 规则；可选添加 `validationMessages()` 或 `validationAttributes()` |
| `SkipsOnFailure` | 接收未通过验证的行并让导入继续 |
| `WithMultipleSheets` | 每个工作表一个导入，按名称或位置指定；文件中没有的工作表会被跳过 |

没有 `SkipsOnFailure` 时，未通过验证的行不会被处理，文件其余部分照常处理，结束时抛出带有所有 `Failure`（行号、按属性分组的消息、值）的 `ImportValidationException`。如需要全有或全无，请把导入包在事务中。

不写导入类也可以读取：

```php
$sheets = Excel::toArray('data.xlsx');                    // ['Sheet1' => [[...], ...], ...]，整个文件在内存中
$sheets = Excel::toArray('data.xlsx', headingRow: 1);     // 以标题为键的行

foreach (Excel::rows('data.xlsx', 'Sales', headingRow: 1) as $number => $row) {
    // 流式；$number 是文件中的行号
}
```

## 配置

`config/php-excel.php`：临时目录、查询分块大小、是否冻结标题、标题如何成为键（`slug` 或 `none`）、CSV 选项（分隔符、BOM、公式防护）以及 PDF 纸张。

## 开发

```bash
composer install
composer test
```

## 许可

[MIT](../../LICENSE)
