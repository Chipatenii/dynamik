<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Domain\Identity\Enums\StaffRole;
use App\Support\Text;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Adding or changing a staff member (PHASES.md P1-09). The route's permission
 * middleware and the controller's Gate check decide who may send it.
 */
final class StaffMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'role' => ['required', 'string', Rule::enum(StaffRole::class)],
        ];

        if ($this->isMethod('post')) {
            $rules['email'] = ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')];
        } else {
            $rules['active'] = ['required', 'boolean'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => Text::get('admin.name_required'),
            'name.max' => Text::get('admin.name_too_long'),
            'email.required' => Text::get('admin.email_required'),
            'email.email' => Text::get('admin.email_format'),
            'email.max' => Text::get('admin.email_format'),
            'email.unique' => Text::get('admin.email_taken'),
            'role.required' => Text::get('admin.role_required'),
            'role.enum' => Text::get('admin.role_required'),
        ];
    }

    public function role(): StaffRole
    {
        return StaffRole::from($this->string('role')->toString());
    }
}
