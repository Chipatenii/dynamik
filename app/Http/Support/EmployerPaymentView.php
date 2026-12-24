<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Collections\Models\DeductionSchedule;
use App\Domain\EmployerPayments\Models\EmployerRemittance;
use App\Domain\EmployerPayments\Support\EmployerBalance;
use App\Domain\Identity\Models\User;
use App\Support\LusakaTime;
use App\Support\MoneyFormatter;
use Brick\Money\Money;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\URL;

/**
 * What an employer paid and still owes, as the staff and employer portals show it
 * (PHASES.md P2-E3). References, reasons and proofs are for staff only.
 */
final class EmployerPaymentView
{
    /**
     * What is owed, or what was paid beyond it after Accounts changed an answer.
     *
     * @return array{owed: string, credit: string|null}
     */
    public static function balance(Money $balance): array
    {
        return [
            'owed' => MoneyFormatter::format($balance->isNegative() ? Money::zero('ZMW') : $balance),
            'credit' => $balance->isNegative() ? MoneyFormatter::format($balance->abs()) : null,
        ];
    }

    /**
     * One payday for its employer.
     *
     * @return array<string, mixed>
     */
    public static function forEmployer(DeductionSchedule $schedule): array
    {
        $owed = EmployerBalance::owedFor($schedule->employer_id, $schedule->payday);
        $payments = EmployerRemittance::forPayday($schedule->employer_id, $schedule->payday)->whereNull('reversed_at')->orderBy('id')->get();
        $waiting = $payments->firstWhere('recorded_at', null);

        return [
            ...self::balance($owed),
            'canUpload' => $owed->isPositive(),
            'payBy' => LusakaTime::formatForText($schedule->payday->addDays($schedule->employer->remittance_due_days)),
            'proofUploadedOn' => $waiting?->uploaded_at === null ? null : LusakaTime::formatForText($waiting->uploaded_at),
            'received' => array_values($payments->whereNotNull('recorded_at')->map(static fn (EmployerRemittance $payment): array => [
                'id' => $payment->id,
                'receivedOn' => $payment->received_on === null ? null : LusakaTime::formatForTable($payment->received_on),
                'amount' => AdvanceView::money($payment->amount_ngwee),
            ])->all()),
        ];
    }

    /**
     * One payday for staff. Only Accounts get the links to the proofs.
     *
     * @return array<string, mixed>
     */
    public static function forStaff(DeductionSchedule $schedule, bool $accounts): array
    {
        $owed = EmployerBalance::owedFor($schedule->employer_id, $schedule->payday);
        $payments = EmployerRemittance::forPayday($schedule->employer_id, $schedule->payday)->with('recordedBy:id,name')->orderByDesc('id')->get();
        $waiting = $payments->firstWhere('recorded_at', null);

        return [
            ...self::balance($owed),
            'today' => LusakaTime::today()->toDateString(),
            'canRecord' => $accounts && $owed->isPositive(),
            'canReverse' => $accounts,
            'proof' => $waiting?->uploaded_at === null ? null : [
                'uploadedOn' => LusakaTime::formatForTable($waiting->uploaded_at),
                'url' => $accounts ? self::proofUrl($waiting) : null,
            ],
            'rows' => array_values($payments->whereNotNull('recorded_at')->map(static fn (EmployerRemittance $payment): array => [
                'id' => $payment->id,
                'receivedOn' => $payment->received_on === null ? null : LusakaTime::formatForTable($payment->received_on),
                'amount' => AdvanceView::money($payment->amount_ngwee),
                'reference' => $payment->reference,
                'recordedBy' => $payment->recordedBy instanceof User ? $payment->recordedBy->name : null,
                'proofUrl' => $accounts && $payment->proof_path !== null ? self::proofUrl($payment) : null,
                'reversalReason' => $payment->reversal_reason,
            ])->all()),
        ];
    }

    // A short-lived signed link, so a copied address stops working (CLAUDE.md section 6, rule 14).
    private static function proofUrl(EmployerRemittance $payment): string
    {
        return URL::temporarySignedRoute('admin.remittances.proof', now()->addMinutes(Config::integer('kyc.link_minutes')), ['remittance' => $payment->id]);
    }
}
