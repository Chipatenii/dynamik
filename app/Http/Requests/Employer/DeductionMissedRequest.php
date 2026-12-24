<?php

declare(strict_types=1);

namespace App\Http\Requests\Employer;

use App\Support\Text;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Why a repayment was not deducted (PHASES.md P2-E1). Dynamik sees it, the borrower does not.
 */
final class DeductionMissedRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The controller's Gate check and the employer scope decide who may send it.
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:500']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => Text::get('employer.deduction_reason_required'),
            'reason.string' => Text::get('employer.deduction_reason_required'),
            'reason.max' => Text::get('employer.reason_too_long'),
        ];
    }

    public function reason(): string
    {
        return trim($this->string('reason')->toString());
    }
}
