<?php

declare(strict_types=1);

namespace App\Http\Requests\Borrower;

use App\Http\Requests\Borrower\Concerns\AdvanceTerms;
use App\Support\Text;
use Illuminate\Foundation\Http\FormRequest;

/**
 * An application for an advance (PHASES.md P2-04). The files are uploaded before it, one at a
 * time, and checked by ApplyForAdvance (SYSTEM_DESIGN.md section 6.8).
 */
final class ApplyForAdvanceRequest extends FormRequest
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
        return [
            ...$this->termsRules(),
            'application_key' => ['required', 'uuid'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [...$this->termsMessages(), 'application_key.*' => Text::get('borrower.apply_reload')];
    }

    public function applicationKey(): string
    {
        return strtolower($this->string('application_key')->toString());
    }
}
