<?php

declare(strict_types=1);

namespace App\Http\Requests\Employer;

use App\Domain\Employers\Data\PendingApplicant;
use App\Domain\Employers\Enums\ApplicantRole;
use App\Domain\Identity\Support\ZambianMobile;
use App\Support\Text;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LogicException;

/**
 * The first step of employer self-registration (DYN-CR-002, P1-D1): who is applying. The
 * applicant is the HR or the payroll contact (Innocent, 12 December 2026).
 */
final class RegisterApplicantRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Open to guests. The guest:employer middleware keeps logged-in users out.
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:20', static function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || ZambianMobile::normalise($value) === null) {
                    $fail(Text::get('employer.phone_format'));
                }
            }],
            'role' => ['required', Rule::enum(ApplicantRole::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.*' => Text::get('employer.applicant_name_required'),
            'email.required' => Text::get('employer.email_required'),
            'email.*' => Text::get('employer.email_format'),
            'phone.required' => Text::get('employer.phone_required'),
            'phone.string' => Text::get('employer.phone_format'),
            'phone.max' => Text::get('employer.phone_format'),
            'role.*' => Text::get('employer.applicant_role_required'),
        ];
    }

    public function applicant(): PendingApplicant
    {
        return new PendingApplicant(
            name: trim($this->string('name')->toString()),
            email: strtolower(trim($this->string('email')->toString())),
            phone: ZambianMobile::normalise($this->string('phone')->toString()) ?? throw new LogicException('Validated above.'),
            role: ApplicantRole::from($this->string('role')->toString()),
        );
    }
}
