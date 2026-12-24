<?php

declare(strict_types=1);

namespace App\Http\Requests\Borrower;

use App\Domain\Identity\Models\User;
use App\Support\Text;
use Illuminate\Foundation\Http\FormRequest;

final class EmailRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Borrowers only ever change their own login, taken from the session.
        return $this->user('borrower') instanceof User;
    }

    /**
     * Lower case, as every address is stored that way.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(['email' => strtolower(trim($this->string('email')->toString()))]);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['email' => self::emailRules()];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return self::emailMessages();
    }

    public function email(): string
    {
        return $this->string('email')->toString();
    }

    /**
     * Shared with sign-up. One account for each address, across every portal (Innocent, 24 Dec 2026).
     *
     * @return list<string>
     */
    public static function emailRules(): array
    {
        return ['bail', 'required', 'string', 'max:255', 'email:rfc,filter', 'unique:users,email'];
    }

    /**
     * @return array<string, string>
     */
    public static function emailMessages(): array
    {
        return [
            'email.required' => Text::get('borrower.email_required'),
            'email.unique' => Text::get('borrower.email_taken'),
            'email.*' => Text::get('borrower.email_format'),
        ];
    }
}
