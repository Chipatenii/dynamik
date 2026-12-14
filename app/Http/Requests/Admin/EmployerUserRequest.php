<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\ZambianMobile;
use App\Support\Text;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class EmployerUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            // For the SMS sent when a new employee registers (SYSTEM_DESIGN.md section 6.1).
            'phone' => ['nullable', 'string', 'max:20'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => Text::get('admin.name_required'),
            'name.max' => Text::get('admin.name_too_long'),
            'email.required' => Text::get('admin.email_required'),
            'email.email' => Text::get('admin.email_format'),
            'email.max' => Text::get('admin.email_format'),
            'email.unique' => Text::get('admin.contact_email_taken'),
            'phone.max' => Text::get('borrower.phone_format'),
        ];
    }

    /**
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $phone = $this->string('phone')->toString();

                if ($phone === '') {
                    return;
                }

                $normalised = ZambianMobile::normalise($phone);

                if ($normalised === null) {
                    $validator->errors()->add('phone', Text::get('borrower.phone_format'));
                } elseif (User::query()->where('phone', $normalised)->exists()) {
                    // Mobile numbers are unique across every Dynamik account.
                    $validator->errors()->add('phone', Text::get('admin.phone_taken'));
                }
            },
        ];
    }

    public function phone(): ?string
    {
        $phone = $this->string('phone')->toString();

        return $phone === '' ? null : ZambianMobile::normalise($phone);
    }
}
