<?php

declare(strict_types=1);

namespace App\Http\Requests\Borrower;

use App\Domain\Identity\Support\EmailCodes;
use App\Domain\Identity\Support\LoginName;
use App\Domain\Identity\Support\ZambianMobile;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

final class ForgotPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Open to guests. The code proves who they are.
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.required' => EmailCodes::text('login_name_required'),
            'phone.string' => EmailCodes::text('login_name_format'),
            'phone.max' => EmailCodes::text('login_name_format'),
        ];
    }

    /**
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $validator->errors()->has('phone') && ! $this->isLoginName()) {
                    $validator->errors()->add('phone', EmailCodes::text('login_name_format'));
                }
            },
        ];
    }

    public function loginName(): string
    {
        return LoginName::normalise($this->string('phone')->toString());
    }

    private function isLoginName(): bool
    {
        return ZambianMobile::normalise($this->string('phone')->toString()) !== null
            || (EmailCodes::enabled() && LoginName::isEmail($this->loginName()));
    }
}
