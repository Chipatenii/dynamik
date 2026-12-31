<?php

declare(strict_types=1);

namespace App\Http\Requests\Borrower;

use App\Domain\Identity\Support\ZambianMobile;
use App\Domain\Payouts\Enums\MobileMoneyProvider;
use App\Support\Text;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LogicException;

/**
 * The mobile money number a borrower wants to be paid on (PHASES.md P1-C6).
 */
final class PayoutAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The controller checks the borrower's policy.
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'advance' => ['nullable', 'integer', 'min:1'],
            'provider' => ['required', Rule::enum(MobileMoneyProvider::class)],
            'number' => ['required', 'string', 'max:20', static function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || ZambianMobile::normalise($value) === null) {
                    $fail(Text::get('borrower.phone_format'));
                }
            }],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'provider.required' => Text::get('borrower.payout_provider_required'),
            'provider.enum' => Text::get('borrower.payout_provider_required'),
            'number.required' => Text::get('borrower.phone_required'),
            'number.string' => Text::get('borrower.phone_format'),
            'number.max' => Text::get('borrower.phone_format'),
        ];
    }

    public function provider(): MobileMoneyProvider
    {
        return MobileMoneyProvider::from($this->string('provider')->toString());
    }

    public function number(): string
    {
        return ZambianMobile::normalise($this->string('number')->toString()) ?? throw new LogicException('Validated above.');
    }
}
