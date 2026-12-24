<?php

declare(strict_types=1);

namespace App\Http\Requests\Borrower;

use App\Domain\Collections\Enums\RepaymentKind;
use App\Domain\Collections\Enums\RepaymentRequestType;
use App\Support\Text;
use Brick\Money\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * What the borrower wants to repay (PHASES.md P2-X2).
 */
final class RepaymentChoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The controller's Gate check decides whose advance it is.
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(RepaymentRequestType::class)],
            'amount' => ['exclude_unless:type,part', 'required', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'tenure' => ['exclude_unless:type,part', 'nullable', Rule::in(RepaymentKind::earlyPart())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'type.*' => Text::get('borrower.repayment_type_required'),
            'amount.required' => Text::get('borrower.repayment_amount_required'),
            'amount.*' => Text::get('estimator.amount_format'),
            'tenure.*' => Text::get('borrower.repayment_tenure_required'),
        ];
    }

    public function type(): RepaymentRequestType
    {
        return RepaymentRequestType::from($this->string('type')->toString());
    }

    public function amount(): ?Money
    {
        return $this->type() === RepaymentRequestType::Part ? Money::of($this->string('amount')->toString(), 'ZMW') : null;
    }

    public function tenure(): ?RepaymentKind
    {
        return $this->type() === RepaymentRequestType::Part ? RepaymentKind::tryFrom($this->string('tenure')->toString()) : null;
    }
}
