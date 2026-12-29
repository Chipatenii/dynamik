<?php

declare(strict_types=1);

namespace App\Http\Requests\Borrower;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\ZambianMobile;
use App\Support\Text;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use LogicException;

final class PhoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Borrowers only ever change their own login, taken from the session.
        return $this->user('borrower') instanceof User;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['phone' => ['required', 'string', 'max:20']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.required' => Text::get('borrower.phone_required'),
            'phone.*' => Text::get('borrower.phone_format'),
        ];
    }

    /**
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('phone')) {
                    return;
                }

                $phone = ZambianMobile::normalise($this->string('phone')->toString());

                if ($phone === null) {
                    $validator->errors()->add('phone', Text::get('borrower.phone_format'));
                } elseif (User::query()->where('phone', $phone)->whereKeyNot($this->user('borrower')?->getAuthIdentifier())->exists()) {
                    $validator->errors()->add('phone', Text::get('borrower.phone_taken'));
                }
            },
        ];
    }

    public function phone(): string
    {
        return ZambianMobile::normalise($this->string('phone')->toString())
            ?? throw new LogicException('Read the number only after it has passed validation.');
    }
}
