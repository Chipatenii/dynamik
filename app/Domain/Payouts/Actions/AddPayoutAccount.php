<?php

declare(strict_types=1);

namespace App\Domain\Payouts\Actions;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Notifications\AdvanceNotifier;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Payouts\Enums\MobileMoneyProvider;
use App\Domain\Payouts\Exceptions\PayoutRefused;
use App\Domain\Payouts\Models\PayoutAccount;
use Illuminate\Support\Facades\DB;

/**
 * A borrower adds the mobile money number they want to be paid on. It replaces their
 * current one and waits for Accounts to check the registered name (Innocent, 8 December
 * 2026). Refused while a payout is on its way, so the money can't go to a number changed
 * halfway.
 */
final readonly class AddPayoutAccount
{
    public function __construct(private AdvanceNotifier $notifier) {}

    /**
     * @param  string  $number  A Zambian mobile number in E.164, already checked by the form.
     *
     * @throws PayoutRefused
     */
    public function handle(Borrower $borrower, MobileMoneyProvider $provider, #[\SensitiveParameter] string $number): PayoutAccount
    {
        $account = DB::transaction(function () use ($borrower, $provider, $number): PayoutAccount {
            Borrower::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($borrower->id);

            $payingOut = Advance::query()->withoutGlobalScopes()
                ->where('borrower_id', $borrower->id)
                ->where('status', AdvanceStatus::PayingOut->value)
                ->exists();

            if ($payingOut) {
                throw new PayoutRefused('payout_account_locked');
            }

            PayoutAccount::query()
                ->where('borrower_id', $borrower->id)
                ->whereNull('replaced_at')
                ->lockForUpdate()
                ->get()
                ->each(static function (PayoutAccount $old): void {
                    $old->replaced_at = now()->toImmutable();
                    $old->save();
                });

            return PayoutAccount::query()->create([
                'borrower_id' => $borrower->id,
                'provider' => $provider,
                'number' => $number,
            ]);
        });

        $this->notifier->payoutAccountAdded($account);

        return $account;
    }
}
