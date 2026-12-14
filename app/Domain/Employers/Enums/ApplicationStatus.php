<?php

declare(strict_types=1);

namespace App\Domain\Employers\Enums;

/**
 * An employer application's state (SYSTEM_DESIGN.md sections 4 and 6.6). The applicant
 * edits it only while it is a draft or changes were requested.
 */
enum ApplicationStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case ChangesRequested = 'changes_requested';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function allowsChanges(): bool
    {
        return $this === self::Draft || $this === self::ChangesRequested;
    }
}
