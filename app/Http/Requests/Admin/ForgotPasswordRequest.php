<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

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
            'email.required' => Text::get('admin.email_required'),
            'email.string' => Text::get('admin.email_format'),
            'email.email' => Text::get('admin.email_format'),
            'email.max' => Text::get('admin.email_format'),
        ];
    }

    public function email(): string
    {
        return strtolower(trim($this->string('email')->toString()));
    }
}
