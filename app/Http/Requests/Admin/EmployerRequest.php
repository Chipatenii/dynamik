<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Domain\Employers\Data\EmployerDetails;
use App\Domain\Employers\Enums\EmployerStatus;
use App\Domain\Employers\Models\Employer;
use App\Http\Requests\Admin\Concerns\EmployerSettings;
use App\Support\Text;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Adding or changing an employer (PHASES.md P1-X1, P1-C4 and P1-D5).
 */
final class EmployerRequest extends FormRequest
{
    use EmployerSettings;

    public function authorize(): bool
    {
        // The route's permission middleware and the controller's Gate check decide.
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $employer = $this->route('employer');

        return [
            ...$this->settingsRules($employer instanceof Employer ? $employer->id : null),
            'status' => ['required', 'string', Rule::in(array_map(static fn (EmployerStatus $status): string => $status->value, self::statuses($employer instanceof Employer ? $employer : null)))],
        ];
    }

    /**
     * A hold is not chosen or ended here (PHASES.md P2-E5).
     *
     * @return list<EmployerStatus>
     */
    public static function statuses(?Employer $employer): array
    {
        return $employer?->status === EmployerStatus::OnHold ? [EmployerStatus::OnHold] : [EmployerStatus::Active, EmployerStatus::Inactive];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...$this->settingsMessages(),
            'status.*' => Text::get('admin.employer_status_required'),
        ];
    }

    public function details(): EmployerDetails
    {
        return $this->employerDetails(EmployerStatus::from($this->string('status')->toString()));
    }
}
