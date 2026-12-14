<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Support\Text;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A reason the employer applicant will see, for sending an application back or rejecting it (P1-D4).
 */
final class ApplicationReasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route needs the approve employers permission, checked again in the controller.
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
            'reason.required' => Text::get('admin.applicant_reason_required'),
            'reason.string' => Text::get('admin.applicant_reason_required'),
            'reason.max' => Text::get('admin.reason_too_long'),
        ];
    }

    public function reason(): string
    {
        return trim($this->string('reason')->toString());
    }
}
