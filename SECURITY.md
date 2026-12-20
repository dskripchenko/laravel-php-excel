# Security policy

Report vulnerabilities privately through
[GitHub security advisories](https://github.com/dskripchenko/laravel-php-excel/security/advisories/new)
rather than a public issue. You will get an answer within a few days.

Spreadsheets from users are untrusted input. The package leaves reading to
php-excel, which limits zip and XML sizes and refuses external entities; CSV
exports prefix cells that start with `=`, `+`, `-` or `@` unless you switch
`php-excel.csv.escape_formulas` off.
