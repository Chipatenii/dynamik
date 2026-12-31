<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Models\Advance;
use App\Domain\Identity\Support\ZambianMobile;
use App\Domain\Payouts\Models\PayoutAccount;

/**
 * A payout account as the portals show it. The borrower sees only the last digits; only
 * Accounts, who send the money, see the whole number.
 */
final class PayoutAccountView
{
    // Hint for the UI only. AddPayoutAccount checks again inside its transaction.
    public static function locked(int $borrowerId): bool
    {
        return Advance::query()->where('borrower_id', $borrowerId)
            ->where('status', AdvanceStatus::PayingOut->value)->exists();
    }

    /**
     * @return array<string, string|bool|null>
     */
    public static function forBorrower(PayoutAccount $account): array
    {
        return [
            'provider' => $account->provider->value,
            'ending' => substr($account->number, -3),
            'state' => self::state($account),
        ];
    }

    /**
     * @return array<string, string|int|bool|null>
     */
    public static function forAccounts(PayoutAccount $account): array
    {
        return [
            'id' => $account->id,
            'provider' => $account->provider->value,
            'number' => ZambianMobile::format($account->number),
            'registeredName' => $account->registered_name,
            'state' => self::state($account),
        ];
    }

    // waiting: not checked yet; matches: in the borrower's own name; different: in another name.
    private static function state(PayoutAccount $account): string
    {
        return match (true) {
            $account->verified_at === null => 'waiting',
            $account->name_matches === true => 'matches',
            default => 'different',
        };
    }
}
