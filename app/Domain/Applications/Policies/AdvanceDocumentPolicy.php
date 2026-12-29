<?php

declare(strict_types=1);

namespace App\Domain\Applications\Policies;

use App\Domain\Applications\Models\AdvanceDocument;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;

/**
 * A borrower removes only their own files, and only before they are sent with an application
 * (CLAUDE.md section 6, rule 4). Who opens a file sent with one is AdvancePolicy::viewDocument.
 */
final class AdvanceDocumentPolicy
{
    public function delete(User $user, AdvanceDocument $document): bool
    {
        return $user->type === UserType::Borrower
            && $document->advance_id === null
            && Borrower::query()->withoutGlobalScopes()->whereKey($document->borrower_id)->where('user_id', $user->id)->exists();
    }
}
