<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Support\Text;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A reason the borrower will see, for rejecting or suspending an account.
 */
final class ReasonRequest extends FormRequest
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
        return ['reason' => ['required', 'string', 'max:500']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => Text::get('admin.reason_required'),
            'reason.string' => Text::get('admin.reason_required'),
            'reason.max' => Text::get('admin.reason_too_long'),
        ];
    }

    public function reason(): string
    {
        return trim($this->string('reason')->toString());
    }
}
