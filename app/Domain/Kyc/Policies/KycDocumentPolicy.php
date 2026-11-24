<?php

declare(strict_types=1);

namespace App\Domain\Kyc\Policies;

use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use App\Domain\Kyc\Models\KycDocument;

/**
 * A borrower reaches only their own documents (CLAUDE.md section 6, rule 4). Staff
 * access arrives with KYC review in P1-08.
 */
final class KycDocumentPolicy
{
    public function view(User $user, KycDocument $document): bool
    {
        return $this->owns($user, $document);
    }

    public function delete(User $user, KycDocument $document): bool
    {
        return $this->owns($user, $document);
    }

    private function owns(User $user, KycDocument $document): bool
    {
        return $user->type === UserType::Borrower
            && Borrower::query()->whereKey($document->borrower_id)->where('user_id', $user->id)->exists();
    }
}
