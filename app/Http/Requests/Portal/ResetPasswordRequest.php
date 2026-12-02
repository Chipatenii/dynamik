<?php

declare(strict_types=1);

namespace App\Http\Requests\Portal;

use App\Domain\Identity\Enums\Portal;
use App\Domain\Identity\Rules\StrongPassword;
use App\Support\Text;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Config;

final class ResetPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The emailed token is checked by the password broker.
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:'.Config::integer('identity.password_min_length'), 'max:255', 'confirmed', new StrongPassword],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'token.required' => Text::get(Portal::fromRequest($this)->lang('link_invalid')),
            'email.required' => Text::get(Portal::fromRequest($this)->lang('link_invalid')),
            'email.email' => Text::get(Portal::fromRequest($this)->lang('link_invalid')),
            'password.required' => Text::get('borrower.password_required'),
            'password.min' => Text::get('borrower.password_too_short', ['min' => Config::integer('identity.password_min_length')]),
            'password.max' => Text::get('borrower.password_too_long'),
            'password.confirmed' => Text::get('borrower.password_mismatch'),
        ];
    }
}
