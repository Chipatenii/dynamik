<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Http\Requests\Admin\Concerns\EmployerSettings;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Uploading or replacing an employer's signed MOU on its page (PHASES.md P1-D5).
 */
final class UploadSignedMouRequest extends FormRequest
{
    use EmployerSettings;

    public function authorize(): bool
    {
        // The route's permission middleware and the controller's Gate check decide.
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return $this->signedMouRules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->signedMouMessages();
    }
}
