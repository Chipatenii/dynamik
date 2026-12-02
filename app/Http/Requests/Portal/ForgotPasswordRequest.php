<?php

declare(strict_types=1);

namespace App\Http\Requests\Portal;

use App\Domain\Identity\Enums\Portal;
use App\Support\Text;
use Illuminate\Foundation\Http\FormRequest;

final class ForgotPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['email' => ['required', 'string', 'email', 'max:255']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.required' => Text::get(Portal::fromRequest($this)->lang('email_required')),
            'email.string' => Text::get(Portal::fromRequest($this)->lang('email_format')),
            'email.email' => Text::get(Portal::fromRequest($this)->lang('email_format')),
            'email.max' => Text::get(Portal::fromRequest($this)->lang('email_format')),
        ];
    }

    public function email(): string
    {
        return strtolower(trim($this->string('email')->toString()));
    }
}
