<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Documents;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Models\Advance;
use App\Domain\Collections\Models\Repayment;
use App\Domain\Ledger\Support\Ledger;
use App\Support\LusakaTime;
use App\Support\MoneyFormatter;
use App\Support\Text;
use Brick\Money\Money;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use LogicException;

/**
 * The letter saying an advance is fully repaid (PHASES.md P2-16). It is made from the
 * advance as it is now, so it is gone as soon as the last repayment is reversed.
 */
final class ClosureLetter
{
    public static function isAvailable(Advance $advance): bool
    {
        return $advance->status === AdvanceStatus::Repaid
            && Ledger::balance($advance->id)->isZero()
            && self::isReady();
    }

    /**
     * Production gives no letters until the client has approved the wording and the
     * signature is on the server.
     */
    public static function isReady(): bool
    {
        return ! App::isProduction() || (self::isApproved() && self::signature() !== null);
    }

    /**
     * @return array<string, mixed>
     */
    public static function data(Advance $advance): array
    {
        $repaidOn = Repayment::live($advance->id)->orderByDesc('received_on')->first()?->received_on;

        if ($repaidOn === null || $advance->payout_date === null) {
            throw new LogicException("Advance {$advance->id} has no repayment or payout date.");
        }

        return [
            'title' => Text::get('documents.closure_heading'),
            'date' => LusakaTime::formatForText(LusakaTime::today()),
            'name' => $advance->borrower->user->name,
            'draft' => ! self::isApproved(),
            'facts' => [
                Text::get('documents.advance_label') => (string) $advance->id,
                Text::get('documents.applied_label') => MoneyFormatter::format(Money::ofMinor($advance->principal_ngwee, 'ZMW')),
                Text::get('documents.paid_out_label') => LusakaTime::formatForText($advance->payout_date),
                Text::get('documents.repaid_label') => LusakaTime::formatForText($repaidOn),
            ],
            'signature' => self::signature(),
        ];
    }

    private static function isApproved(): bool
    {
        return Config::boolean('advances.closure_letter_approved');
    }

    /**
     * The scanned signature, kept on the private disk and used only here (SYSTEM_DESIGN.md
     * section 10). Null until the client sends it.
     */
    private static function signature(): ?string
    {
        $image = Storage::disk(Config::string('kyc.disk'))->get(Config::string('advances.signature_path'));

        return $image === null ? null : 'data:image/png;base64,'.base64_encode($image);
    }
}
