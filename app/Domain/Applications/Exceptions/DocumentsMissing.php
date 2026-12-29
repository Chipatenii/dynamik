<?php

declare(strict_types=1);

namespace App\Domain\Applications\Exceptions;

use App\Domain\Applications\Enums\AdvanceDocumentType;
use RuntimeException;

/**
 * The application cannot be submitted yet: these documents are ticked for the employer and
 * do not have enough files (SYSTEM_DESIGN.md section 6.8).
 */
final class DocumentsMissing extends RuntimeException
{
    /**
     * @param  non-empty-list<AdvanceDocumentType>  $types
     */
    public function __construct(public readonly array $types)
    {
        parent::__construct('Some documents for this application are missing.');
    }
}
