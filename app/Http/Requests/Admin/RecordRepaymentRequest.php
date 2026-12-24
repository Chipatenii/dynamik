<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Domain\Collections\Enums\RepaymentChannel;
use App\Domain\Collections\Enums\RepaymentKind;
use App\Support\LusakaTime;
use App\Support\Text;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LogicException;

/**
 * Accounts record money received (PHASES.md P2-10).
 */
final class RecordRepaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route's permission and the controller's Gate check decide who may send it.
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'channel' => ['required', Rule::enum(RepaymentChannel::class)->except([RepaymentChannel::EmployerDeduction])],
            'kind' => ['nullable', Rule::enum(RepaymentKind::class)->except([RepaymentKind::PartDirect])],
            'reference' => ['required', 'string', 'max:64'],
            'received_on' => ['required', 'string', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount.required' => Text::get('admin.repayment_amount_required'),
            'amount.*' => Text::get('estimator.amount_format'),
            'channel.*' => Text::get('admin.repayment_channel_required'),
            'kind.*' => Text::get('admin.repayment_kind_required'),
            'reference.max' => Text::get('admin.reference_too_long'),
            'reference.*' => Text::get('admin.repayment_reference_required'),
            'received_on.required' => Text::get('admin.repayment_date_required'),
            'received_on.*' => Text::get('admin.date_format'),
        ];
    }

    public function amount(): Money
    {
        return Money::of($this->string('amount')->toString(), 'ZMW');
    }

    public function channel(): RepaymentChannel
    {
        return RepaymentChannel::from($this->string('channel')->toString());
    }

    public function kind(): RepaymentKind
    {
        return RepaymentKind::tryFrom($this->string('kind')->toString()) ?? RepaymentKind::Standard;
    }

    public function reference(): string
    {
        return $this->string('reference')->toString();
    }

    public function receivedOn(): CarbonImmutable
    {
        return LusakaTime::parseDate($this->string('received_on')->toString()) ?? throw new LogicException('Validated above.');
    }
}
