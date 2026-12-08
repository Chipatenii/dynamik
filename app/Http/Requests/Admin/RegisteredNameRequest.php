<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Support\Text;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The name a mobile money number is registered to, as Accounts found it.
 */
final class RegisteredNameRequest extends FormRequest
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
        return ['registered_name' => ['required', 'string', 'max:255']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'registered_name.required' => Text::get('admin.registered_name_required'),
            'registered_name.string' => Text::get('admin.registered_name_required'),
            'registered_name.max' => Text::get('admin.registered_name_too_long'),
        ];
    }

    public function registeredName(): string
    {
        return trim($this->string('registered_name')->toString());
    }
}
