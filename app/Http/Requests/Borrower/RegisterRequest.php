<?php

declare(strict_types=1);

namespace App\Http\Requests\Borrower;

use App\Domain\Employers\Enums\EmployerStatus;
use App\Domain\Identity\Data\PendingRegistration;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Rules\StrongPassword;
use App\Domain\Identity\Support\EmailCodes;
use App\Domain\Identity\Support\Nrc;
use App\Domain\Identity\Support\NrcHasher;
use App\Domain\Identity\Support\ZambianMobile;
use App\Support\Text;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use LogicException;

final class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Sign-up is open to guests. The guest:borrower middleware keeps logged-in borrowers out.
        return true;
    }

    /**
     * Addresses are stored in lower case, so the duplicate check sees every spelling.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('email')) {
            $this->merge(['email' => strtolower(trim($this->string('email')->toString()))]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'nrc' => ['required', 'string', 'max:20'],
            'phone' => ['required', 'string', 'max:20'],
            // PHASES.md P1-R5. Ignored while email codes are switched off.
            ...(EmailCodes::enabled() ? ['email' => EmailRequest::emailRules()] : []),
            // Only active MOU employers can be chosen (PHASES.md P1-C1).
            'employer_id' => ['required', 'integer', Rule::exists('employers', 'id')->where('status', EmployerStatus::Active->value)],
            'employee_number' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string', 'min:'.Config::integer('identity.password_min_length'), 'max:255', 'confirmed', new StrongPassword],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => Text::get('borrower.name_required'),
            'name.string' => Text::get('borrower.name_required'),
            'name.max' => Text::get('borrower.name_too_long'),
            'nrc.required' => Text::get('borrower.nrc_required'),
            'nrc.string' => Text::get('borrower.nrc_format'),
            'nrc.max' => Text::get('borrower.nrc_format'),
            'phone.required' => Text::get('borrower.phone_required'),
            'phone.string' => Text::get('borrower.phone_format'),
            'phone.max' => Text::get('borrower.phone_format'),
            ...EmailRequest::emailMessages(),
            'employer_id.required' => Text::get('borrower.employer_required'),
            'employer_id.integer' => Text::get('borrower.employer_required'),
            'employer_id.exists' => Text::get('borrower.employer_required'),
            'employee_number.required' => Text::get('borrower.employee_number_required'),
            'employee_number.string' => Text::get('borrower.employee_number_required'),
            'employee_number.max' => Text::get('borrower.employee_number_too_long'),
            'password.required' => Text::get('borrower.password_required'),
            'password.string' => Text::get('borrower.password_required'),
            'password.min' => Text::get('borrower.password_too_short', ['min' => Config::integer('identity.password_min_length')]),
            'password.max' => Text::get('borrower.password_too_long'),
            'password.confirmed' => Text::get('borrower.password_mismatch'),
        ];
    }

    /**
     * Format and duplicate checks. Duplicates are found by the NRC's keyed hash, never by
     * decrypting (CLAUDE.md section 6, rule 12).
     *
     * @return list<Closure(Validator): void>
     */
    public function after(NrcHasher $hasher): array
    {
        return [
            function (Validator $validator) use ($hasher): void {
                $errors = $validator->errors();

                if (! $errors->has('nrc')) {
                    $nrc = Nrc::normalise($this->string('nrc')->toString());

                    if ($nrc === null) {
                        $errors->add('nrc', Text::get('borrower.nrc_format'));
                    } elseif (Borrower::query()->where('nrc_hash', $hasher->hash($nrc))->exists()) {
                        $errors->add('nrc', Text::get('borrower.nrc_taken'));
                    }
                }

                // One account per employee number at each employer.
                if (! $errors->has('employer_id') && ! $errors->has('employee_number')
                    && Borrower::query()->where('employer_id', $this->integer('employer_id'))->where('employee_number', $this->employeeNumber())->exists()) {
                    $errors->add('employee_number', Text::get('borrower.employee_number_taken'));
                }

                if (! $errors->has('phone')) {
                    $phone = ZambianMobile::normalise($this->string('phone')->toString());

                    if ($phone === null) {
                        $errors->add('phone', Text::get('borrower.phone_format'));
                    } elseif (User::query()->where('phone', $phone)->exists()) {
                        $errors->add('phone', Text::get('borrower.phone_taken'));
                    }
                }
            },
        ];
    }

    public function pendingRegistration(NrcHasher $hasher): PendingRegistration
    {
        $nrc = Nrc::normalise($this->string('nrc')->toString());
        $phone = ZambianMobile::normalise($this->string('phone')->toString());

        if ($nrc === null || $phone === null) {
            throw new LogicException('Read the registration only after it has passed validation.');
        }

        return new PendingRegistration(
            name: $this->string('name')->toString(),
            nrc: $nrc,
            nrcHash: $hasher->hash($nrc),
            phone: $phone,
            passwordHash: Hash::make($this->string('password')->toString()),
            employerId: $this->integer('employer_id'),
            employeeNumber: $this->employeeNumber(),
            email: EmailCodes::enabled() ? $this->string('email')->toString() : null,
        );
    }

    private function employeeNumber(): string
    {
        return trim($this->string('employee_number')->toString());
    }
}
