<?php

declare(strict_types=1);

namespace App\Domain\Applications\Exceptions;

use RuntimeException;

/**
 * The borrower cannot apply, or not for these terms. The field says which answer to change,
 * or "application" when no answer would help. The message key is in lang/en.
 */
final class ApplicationRefused extends RuntimeException
{
    public const FIELD = 'application';

    /**
     * @param  array<string, string|int>  $replace
     */
    public function __construct(
        public readonly string $field,
        public readonly string $messageKey,
        public readonly array $replace = [],
    ) {
        parent::__construct("Application refused on {$field}.");
    }
}
