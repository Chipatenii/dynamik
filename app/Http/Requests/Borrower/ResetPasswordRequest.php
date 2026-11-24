<?php

declare(strict_types=1);

namespace App\Http\Requests\Borrower;

use App\Domain\Identity\Rules\BorrowerPassword;
use App\Support\Text;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Config;

final class ResetPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The SMS code proves who they are. The flow's state is read from the session.
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'regex:/^\d{'.Config::integer('identity.otp.digits').'}$/'],
            'password' => ['required', 'string', 'min:'.Config::integer('identity.password_min_length'), 'max:255', 'confirmed', new BorrowerPassword],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $digits = ['digits' => Config::integer('identity.otp.digits')];

        return [
            'code.required' => Text::get('borrower.code_required', $digits),
            'code.string' => Text::get('borrower.code_format', $digits),
            'code.regex' => Text::get('borrower.code_format', $digits),
            'password.required' => Text::get('borrower.password_required'),
            'password.string' => Text::get('borrower.password_required'),
            'password.min' => Text::get('borrower.password_too_short', ['min' => Config::integer('identity.password_min_length')]),
            'password.max' => Text::get('borrower.password_too_long'),
            'password.confirmed' => Text::get('borrower.password_mismatch'),
        ];
    }

    public function code(): string
    {
        return $this->string('code')->toString();
    }

    public function password(): string
    {
        return $this->string('password')->toString();
    }
}
