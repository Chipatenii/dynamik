<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Domain\LoanEngine\Data\PricingTerms;
use App\Support\Text;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A new pricing version (PHASES.md P1-X3). Staff type percentages and kwacha. They are
 * turned into basis points and ngwee exactly, as decimals, never as floats
 * (CLAUDE.md section 4).
 */
final class PricingVersionRequest extends FormRequest
{
    // Up to 100 with at most two decimals, such as 5, 11 or 0.83.
    private const PERCENT = '/^(100(\.0{1,2})?|\d{1,2}(\.\d{1,2})?)$/';

    // Kwacha with at most two decimals.
    private const KWACHA = '/^\d{1,9}(\.\d{1,2})?$/';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'application_fee_percent' => ['required', 'string', 'regex:'.self::PERCENT],
            'service_fee_percent' => ['required', 'string', 'regex:'.self::PERCENT],
            'interest_percent' => ['required', 'string', 'regex:'.self::PERCENT],
            'limit_share_percent' => ['required', 'string', 'regex:'.self::PERCENT],
            'min_amount' => ['required', 'string', 'regex:'.self::KWACHA],
            'effective_from' => ['required', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'application_fee_percent.*' => Text::get('admin.percent_format'),
            'service_fee_percent.*' => Text::get('admin.percent_format'),
            'interest_percent.*' => Text::get('admin.percent_format'),
            'limit_share_percent.*' => Text::get('admin.percent_format'),
            'min_amount.*' => Text::get('admin.amount_format'),
            'effective_from.*' => Text::get('admin.date_format'),
        ];
    }

    public function terms(): PricingTerms
    {
        return new PricingTerms(
            applicationFeeBps: $this->basisPoints('application_fee_percent'),
            serviceFeeMonthlyBps: $this->basisPoints('service_fee_percent'),
            interestMonthlyBps: $this->basisPoints('interest_percent'),
            limitShareBps: $this->basisPoints('limit_share_percent'),
            minAmountNgwee: BigDecimal::of($this->string('min_amount')->toString())->multipliedBy(100)->toInt(),
        );
    }

    public function effectiveFrom(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $this->string('effective_from')->toString(), 'Africa/Lusaka') ?: CarbonImmutable::now();
    }

    private function basisPoints(string $field): int
    {
        return BigDecimal::of($this->string($field)->toString())->multipliedBy(100)->toInt();
    }
}
