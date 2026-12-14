<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Domain\Employers\Data\EmployerDetails;
use App\Domain\Employers\Data\PortalContact;
use App\Domain\Employers\Enums\EmployerStatus;
use App\Domain\Employers\Models\EmployerApplication;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\ZambianMobile;
use App\Http\Requests\Admin\Concerns\EmployerSettings;
use App\Support\Text;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use LogicException;

/**
 * Setting up the employer of an approved application (PHASES.md P1-D5): the MOU and payroll
 * settings, the signed MOU, and the second contact who gets a portal login. The applicant is
 * the first contact and already has one.
 */
final class SetUpEmployerRequest extends FormRequest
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
        return [
            ...$this->settingsRules(null),
            ...$this->signedMouRules(),
            'contact_name' => ['required', 'string', 'max:255'],
            'contact_email' => ['required', 'string', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:20'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...$this->settingsMessages(),
            ...$this->signedMouMessages(),
            'contact_name.required' => Text::get('admin.name_required'),
            'contact_name.max' => Text::get('admin.name_too_long'),
            'contact_email.required' => Text::get('admin.email_required'),
            'contact_email.email' => Text::get('admin.email_format'),
            'contact_email.max' => Text::get('admin.email_format'),
            'contact_phone.max' => Text::get('borrower.phone_format'),
        ];
    }

    /**
     * Email addresses and mobile numbers are unique across every account, except that the
     * second contact may be the applicant themselves.
     *
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['contact_email', 'contact_phone'])) {
                    return;
                }

                $email = $this->contactEmail();

                if ($email === $this->applicantEmail()) {
                    return;
                }

                if (User::query()->where('email', $email)->exists()) {
                    $validator->errors()->add('contact_email', Text::get('admin.contact_email_taken'));
                }

                $phone = $this->string('contact_phone')->toString();

                if ($phone === '') {
                    return;
                }

                $normalised = ZambianMobile::normalise($phone);

                if ($normalised === null) {
                    $validator->errors()->add('contact_phone', Text::get('borrower.phone_format'));
                } elseif (User::query()->where('phone', $normalised)->exists()) {
                    $validator->errors()->add('contact_phone', Text::get('admin.phone_taken'));
                }
            },
        ];
    }

    public function details(): EmployerDetails
    {
        return $this->employerDetails(EmployerStatus::Active);
    }

    public function contact(): PortalContact
    {
        $phone = $this->string('contact_phone')->toString();

        return new PortalContact(
            name: trim($this->string('contact_name')->toString()),
            email: $this->contactEmail(),
            phone: $phone === '' ? null : ZambianMobile::normalise($phone),
        );
    }

    private function contactEmail(): string
    {
        return strtolower(trim($this->string('contact_email')->toString()));
    }

    private function applicantEmail(): ?string
    {
        $application = $this->route('application');

        if (! $application instanceof EmployerApplication) {
            throw new LogicException('The route binds the application.');
        }

        $email = User::query()->whereKey($application->user_id)->value('email');

        return is_string($email) ? strtolower($email) : null;
    }
}
