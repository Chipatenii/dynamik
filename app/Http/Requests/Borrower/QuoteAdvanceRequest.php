<?php

declare(strict_types=1);

namespace App\Http\Requests\Borrower;

use App\Http\Requests\Borrower\Concerns\AdvanceTerms;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The charges for an advance the borrower is thinking of applying for (PHASES.md P2-04).
 */
final class QuoteAdvanceRequest extends FormRequest
{
    use AdvanceTerms;

    public function authorize(): bool
    {
        // The controller checks the borrower's policy.
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return $this->termsRules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->termsMessages();
    }
}
