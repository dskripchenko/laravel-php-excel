<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelPhpExcel;

use RuntimeException;

/** Thrown after an import has read the whole file when some rows failed validation. */
final class ImportValidationException extends RuntimeException
{
    /** @param list<Failure> $failures */
    public function __construct(private readonly array $failures)
    {
        $first = $failures[0] ?? null;
        parent::__construct(
            count($failures) . ' row' . (count($failures) === 1 ? '' : 's') . ' failed validation'
            . ($first !== null ? '; row ' . $first->row . ': ' . implode(' ', $first->messages()) : '') . '.',
        );
    }

    /** @return list<Failure> */
    public function failures(): array
    {
        return $this->failures;
    }
}
