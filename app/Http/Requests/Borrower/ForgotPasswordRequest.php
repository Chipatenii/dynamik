<?php

declare(strict_types=1);

namespace App\Http\Requests\Borrower;

use App\Domain\Identity\Support\ZambianMobile;
use App\Support\Text;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use LogicException;

final class ForgotPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Open to guests. The SMS code proves who they are.
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'max:20'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.required' => Text::get('borrower.phone_required'),
            'phone.string' => Text::get('borrower.phone_format'),
            'phone.max' => Text::get('borrower.phone_format'),
        ];
    }

    /**
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $validator->errors()->has('phone') && ZambianMobile::normalise($this->string('phone')->toString()) === null) {
                    $validator->errors()->add('phone', Text::get('borrower.phone_format'));
                }
            },
        ];
    }

    public function phone(): string
    {
        return ZambianMobile::normalise($this->string('phone')->toString())
            ?? throw new LogicException('Read the phone number only after it has passed validation.');
    }
}
