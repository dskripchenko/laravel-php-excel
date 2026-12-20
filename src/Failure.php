<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel;

/** A row of an import that did not pass validation. */
final readonly class Failure
{
    /**
     * @param array<string, list<string>> $errors Messages by attribute.
     * @param array<array-key, mixed> $values The row as it was read.
     */
    public function __construct(
        public int $row,
        public array $errors,
        public array $values,
    ) {
    }

    /** @return list<string> */
    public function messages(): array
    {
        return array_merge(...array_values($this->errors));
    }
}
