<?php

declare(strict_types=1);

namespace App\Http\Requests\Borrower;

use App\Domain\Identity\Support\EmailCodes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Config;

final class VerifyCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The code itself is the check. The flow's state is read from the session.
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'regex:/^\d{'.Config::integer('identity.otp.digits').'}$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $digits = ['digits' => Config::integer('identity.otp.digits')];

        return [
            'code.required' => EmailCodes::text('code_required', $digits),
            'code.string' => EmailCodes::text('code_format', $digits),
            'code.regex' => EmailCodes::text('code_format', $digits),
        ];
    }

    public function code(): string
    {
        return $this->string('code')->toString();
    }
}
