<?php

declare(strict_types=1);

namespace App\Domain\Applications\Exceptions;

use App\Domain\Applications\Enums\AdvanceDocument;
use RuntimeException;

final class ApplicationFileUnreadable extends RuntimeException
{
    public function __construct(
        public readonly AdvanceDocument $document,
        public readonly bool $tooLarge,
    ) {
        parent::__construct("The {$document->value} file could not be read.");
    }
}
