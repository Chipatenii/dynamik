<?php

declare(strict_types=1);

namespace App\Domain\Identity\Rules;

use App\Domain\Identity\Support\CommonPasswords;
use App\Support\Text;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * SECURITY.md item 2: at least one letter and one number, and not a known breached
 * password. The minimum length is checked by the min rule beside it.
 */
final class BorrowerPassword implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        if (preg_match('/\pL/u', $value) !== 1) {
            $fail(Text::get('borrower.password_letters'));

            return;
        }

        if (preg_match('/\pN/u', $value) !== 1) {
            $fail(Text::get('borrower.password_numbers'));

            return;
        }

        if (CommonPasswords::contains($value)) {
            $fail(Text::get('borrower.password_common'));
        }
    }
}
