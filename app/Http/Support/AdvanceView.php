<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Applications\Enums\AdvanceDocumentType;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Models\AdvanceDocument;
use App\Domain\Applications\Support\AdvanceDocuments;
use App\Domain\Collections\Models\Instalment;
use App\Domain\Collections\Models\Repayment;
use App\Domain\Identity\Models\User;
use App\Domain\LoanEngine\LoanCalculator;
use App\Domain\Offers\Models\Offer;
use App\Support\LusakaTime;
use App\Support\MoneyFormatter;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\URL;

/**
 * An advance as the portals show it: amounts through the one money formatter, dates in
 * Lusaka. Never an NRC, account number or salary figure.
 */
final class AdvanceView
{
    /**
     * @return array<string, string|int|bool|null>
     */
    public static function summary(Advance $advance): array
    {
        return [
            'id' => $advance->id,
            'status' => $advance->status->value,
            'payroll' => $advance->isPayroll(),
            'amount' => self::money($advance->principal_ngwee),
            'months' => $advance->tenure_months,
            'repaymentDate' => self::date($advance->repayment_date),
            'appliedOn' => LusakaTime::formatForTable($advance->applied_on),
        ];
    }

    /**
     * The charges summary in CONTENT.md section 11, from the advance's current figures.
     *
     * @return array<string, string|int|bool|null>
     */
    public static function figures(Advance $advance): array
    {
        return self::labelled(
            $advance->principal_ngwee,
            $advance->application_fee_ngwee,
            $advance->payout_amount_ngwee,
            $advance->service_fee_ngwee,
            $advance->interest_ngwee,
            $advance->monthly_repayment_ngwee,
            $advance->total_repayment_ngwee,
            $advance->first_repayment_date,
            $advance->final_repayment_date,
        ) + ['payroll' => $advance->isPayroll(), 'months' => $advance->tenure_months, 'payoutDate' => self::date($advance->payout_date)];
    }

    /**
     * The figures as the offer showed them.
     *
     * @return array<string, string|int|bool|null>
     */
    public static function offer(Offer $offer, Advance $advance): array
    {
        return self::labelled(
            $offer->principal_ngwee,
            $offer->application_fee_ngwee,
            $offer->payout_amount_ngwee,
            $offer->service_fee_ngwee,
            $offer->interest_ngwee,
            $offer->monthly_repayment_ngwee,
            $offer->total_repayment_ngwee,
            $offer->first_repayment_date,
            $offer->final_repayment_date,
        ) + [
            'payroll' => $advance->isPayroll(),
            'months' => $advance->tenure_months,
            'payoutDate' => self::date($offer->payout_date),
            'expiresAt' => LusakaTime::formatDateTimeForTable($offer->expires_at),
        ];
    }

    /**
     * @param  iterable<Instalment>  $instalments
     * @return list<array{number: int, dueDate: string|null, amount: string|null, paid: string|null, status: string}>
     */
    public static function instalments(iterable $instalments): array
    {
        $rows = [];

        foreach ($instalments as $instalment) {
            $rows[] = ['number' => $instalment->number, 'dueDate' => self::date($instalment->due_date), 'amount' => self::money($instalment->amount_ngwee), 'paid' => self::money($instalment->amount_paid_ngwee), 'status' => $instalment->status->value];
        }

        return $rows;
    }

    /**
     * The application's files this person may open (SYSTEM_DESIGN.md section 6.8). Each link is
     * signed and lasts a few minutes (CLAUDE.md section 6, rule 14).
     *
     * @return list<array{id: int, type: string, number: int|null, url: string}>
     */
    public static function documents(Advance $advance, User $viewer, string $route): array
    {
        $documents = $advance->documents()->orderBy('id')->get(['id', 'type']);
        $numbers = AdvanceDocuments::numbers($documents);
        $expires = now()->addMinutes(Config::integer('kyc.link_minutes'));

        return array_values($documents
            ->filter(static fn (AdvanceDocument $document): bool => $viewer->can('viewDocument', [$advance, $document->type]))
            ->sortBy(static fn (AdvanceDocument $document): int|false => array_search($document->type, AdvanceDocumentType::cases(), true))
            ->map(static fn (AdvanceDocument $document): array => [
                'id' => $document->id,
                'type' => $document->type->value,
                'number' => $numbers[$document->id],
                'url' => URL::temporarySignedRoute($route, $expires, ['advance' => $advance->id, 'document' => $document->id]),
            ])
            ->all());
    }

    /**
     * What a repaid advance took in all, and when the last of it was received.
     *
     * @return array{amount: string, date: string|null}
     */
    public static function repaid(Advance $advance): array
    {
        $repayments = Repayment::live($advance->id)->orderBy('received_on')->get(['id', 'amount_ngwee', 'received_on']);
        $amounts = $repayments->map(static fn (Repayment $repayment): Money => Money::ofMinor($repayment->amount_ngwee, 'ZMW'))->all();

        return [
            'amount' => MoneyFormatter::format(App::make(LoanCalculator::class)->sum(...$amounts)),
            'date' => self::date($repayments->last()?->received_on),
        ];
    }

    public static function money(?int $ngwee): ?string
    {
        return $ngwee === null ? null : MoneyFormatter::format(Money::ofMinor($ngwee, 'ZMW'));
    }

    public static function date(?CarbonImmutable $date): ?string
    {
        return $date === null ? null : LusakaTime::formatForText($date);
    }

    /**
     * @return array<string, string|null>
     */
    private static function labelled(int $amount, ?int $fee, ?int $receive, ?int $serviceFee, ?int $interest, ?int $monthly, ?int $total, ?CarbonImmutable $first, ?CarbonImmutable $final): array
    {
        $charges = $serviceFee === null || $interest === null
            ? null
            : App::make(LoanCalculator::class)->sum(Money::ofMinor($serviceFee, 'ZMW'), Money::ofMinor($interest, 'ZMW'))->getMinorAmount()->toInt();

        return [
            'amount' => self::money($amount),
            'applicationFee' => self::money($fee),
            'youReceive' => self::money($receive),
            'charges' => self::money($charges),
            'monthlyRepayment' => self::money($monthly),
            'totalRepayment' => self::money($total),
            'firstRepaymentDate' => self::date($first),
            'finalRepaymentDate' => self::date($final),
        ];
    }
}
