# dskripchenko/laravel-php-excel

> 🌐 [English](../../README.md) · **Deutsch** · [Русский](../ru/README.md) · [中文](../zh/README.md)

[![Tests](https://img.shields.io/github/actions/workflow/status/dskripchenko/laravel-php-excel/tests.yml?branch=main&label=tests&logo=github)](https://github.com/dskripchenko/laravel-php-excel/actions/workflows/tests.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](../../LICENSE)
[![PHP](https://img.shields.io/badge/PHP-8.2%2B-purple.svg)](https://www.php.net)
[![Laravel](https://img.shields.io/badge/Laravel-11%20%7C%2012%20%7C%2013-red.svg)](https://laravel.com)

Laravel-Adapter für [`dskripchenko/php-excel`](https://github.com/dskripchenko/php-excel). Abfragen, Collections und Generatoren als `.xlsx`, `.csv` oder PDF exportieren, als Download, auf eine Disk oder über eine Queue, und Dateien mit Laravel-Validierung in Modelle, Collections und Callbacks importieren. Zeilen werden in beide Richtungen gestreamt, der Speicherbedarf bleibt also unabhängig von der Dateigröße konstant.

## Installation

```bash
composer require dskripchenko/laravel-php-excel
```

Service Provider und Fassade `Excel` werden per Package Discovery registriert. Um die Standardwerte zu ändern:

```bash
php artisan vendor:publish --tag=php-excel-config
```

> Das Paket ist noch nicht veröffentlicht, php-excel ebenfalls nicht. Solange sie nicht auf Packagist liegen, tragen Sie beide Repositories in Ihre `composer.json` ein: `{"type": "vcs", "url": "https://github.com/dskripchenko/laravel-php-excel"}` und `{"type": "vcs", "url": "https://github.com/dskripchenko/php-excel"}`, und fordern Sie `dev-main` an.

## Exporte

Ein Export ist eine Klasse, die sagt, woher die Zeilen kommen und optional, wie das Blatt aussieht. Wählen Sie eine Quelle:

| Interface | Die Zeilen kommen aus |
|---|---|
| `FromQuery` | einer Abfrage, in Blöcken gelesen (nach einer eindeutigen Spalte sortieren) |
| `FromCollection` | einer Collection oder einem beliebigen Iterable |
| `FromArray` | einem Array |
| `FromGenerator` | einem Generator, nie komplett im Speicher |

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
        return ['ID', 'Name', 'Registriert'];
    }

    public function map(mixed $user): array
    {
        return [$user->id, $user->name, $user->created_at];   // Datumswerte werden echte Excel-Daten
    }
}
```

Senden, speichern oder in die Queue stellen:

```php
use Dskripchenko\LaravelPhpExcel\Facades\Excel;

return Excel::download(new UsersExport, 'users.xlsx');      // wird beim Schreiben gestreamt
return (new UsersExport)->download('users.csv');           // der Typ folgt der Endung

Excel::store(new UsersExport, 'reports/users.xlsx', 's3');  // gibt bool zurück
Excel::queue(new UsersExport, 'reports/users.xlsx', 's3');  // ein Queue-Job schreibt die Datei
$bytes = Excel::raw(new UsersExport);                       // nur für kleine Exporte
```

Ein Export in der Queue wird serialisiert, er muss also eine benannte Klasse mit serialisierbaren Eigenschaften sein (Modelle werden über den Schlüssel serialisiert).

Typen sind `xlsx`, `csv` und `pdf`. Eine CSV-Datei enthält ein Blatt, standardmäßig mit BOM und Schutz vor Formel-Injection (siehe Konfiguration). PDF läuft über den Druck von php-excel und braucht `dskripchenko/php-pdf` (für Kyrillisch und Griechisch zusätzlich `dskripchenko/php-pdf-fonts-liberation`).

Zellen können Strings, Zahlen, Booleans, Datumswerte, Backed Enums (ihr Wert), `Stringable`-Objekte sowie Arrays und `Arrayable`-Objekte (als JSON) enthalten. Alles aus php-excel, etwa `Formula`, `Hyperlink` oder `Cell`, wird unverändert durchgereicht.

### Das Blatt gestalten

| Interface | Wirkung |
|---|---|
| `WithHeadings` | schreibt eine Kopfzeile (fett, standardmäßig fixiert) |
| `WithHeadingStyle` | formatiert die Kopfzeile |
| `WithAutoFilter` | fügt der Kopfzeile Filterschaltflächen hinzu |
| `WithTitle` | benennt das Blatt (ungültige Zeichen werden ersetzt, höchstens 31 Zeichen, Duplikate erhalten eine Nummer) |
| `WithColumnWidths` | `['A' => 30]` |
| `WithColumnFormats` | `['C' => '#,##0.00']` |
| `WithMultipleSheets` | `sheets()` liefert pro Blatt einen Export |
| `WithSheetOptions` | erhält die `SheetOptions` von php-excel: Fixieren, Zoom, Seiteneinrichtung |
| `WithAfterSheet` | erhält den `SheetWriter` von php-excel: Verbindungen, bedingte Formate, Datenüberprüfung |
| `WithProperties` | Dokumenteigenschaften |
| `WithChunkSize` | wie viele Zeilen auf einmal aus einer Abfrage gelesen werden |

## Importe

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
(new UsersImport)->import('imports/users.xlsx', 'local');    // ein Pfad auf einer Disk
```

Die Datei kann ein Upload, ein Pfad oder ein Pfad auf einer Disk sein. Eine `.xlsx`-Datei wird am Inhalt erkannt, alles andere wird als CSV gelesen (Trennzeichen und Kodierung werden erraten). Völlig leere Zeilen werden übersprungen, eine leere Zelle ist `null`.

| Interface | Wirkung |
|---|---|
| `ToModel` | `model(array $row)` liefert ein Modell, mehrere oder null; sie werden gespeichert |
| `ToCollection` | `collection(Collection $rows)` |
| `ToArray` | `array(array $rows)` |
| `OnEachRow` | `onRow(array $row, int $number)`; der günstigste Weg, eine große Datei zu lesen |
| `WithHeadingRow` | Zeilen kommen mit den Überschriften als Schlüssel (`slug` oder Klartext, siehe Konfiguration) |
| `WithStartRow` | ab welcher Zeile die Daten beginnen |
| `WithChunkReading` | `ToCollection` und `ToArray` erhalten Blöcke statt der ganzen Datei |
| `WithBatchInserts` | `ToModel` fügt blockweise ein: eine Abfrage pro Block, Zeitstempel werden gesetzt, Modell-Events werden nicht ausgelöst |
| `WithValidation` | Laravel-Regeln pro Zeile; auf Wunsch `validationMessages()` oder `validationAttributes()` ergänzen |
| `SkipsOnFailure` | erhält die fehlgeschlagenen Zeilen und lässt den Import weiterlaufen |
| `WithMultipleSheets` | ein Import pro Blatt, nach Name oder Position; ein Blatt, das die Datei nicht hat, wird übersprungen |

Ohne `SkipsOnFailure` werden Zeilen, die die Validierung nicht bestehen, nicht verarbeitet, der Rest der Datei schon, und am Ende wird eine `ImportValidationException` mit allen `Failure` (Zeilennummer, Meldungen je Attribut, Werte) geworfen. Wollen Sie alles oder nichts, packen Sie den Import in eine Transaktion.

Lesen ohne Import-Klasse:

```php
$sheets = Excel::toArray('data.xlsx');                    // ['Sheet1' => [[...], ...], ...], ganze Datei im Speicher
$sheets = Excel::toArray('data.xlsx', headingRow: 1);     // Zeilen mit den Überschriften als Schlüssel

foreach (Excel::rows('data.xlsx', 'Sales', headingRow: 1) as $number => $row) {
    // gestreamt; $number ist die Zeilennummer in der Datei
}
```

## Konfiguration

`config/php-excel.php`: das Temp-Verzeichnis, die Blockgröße von Abfragen, ob Überschriften fixiert werden, wie Überschriften zu Schlüsseln werden (`slug` oder `none`), CSV-Optionen (Trennzeichen, BOM, Formelschutz) und das PDF-Papier.

## Entwicklung

```bash
composer install
composer test
```

## Lizenz

[MIT](../../LICENSE)
