<?php

declare(strict_types=1);

namespace App\Http\Requests\Portal;

use App\Domain\Identity\Enums\Portal;
use App\Support\Text;
use Illuminate\Foundation\Http\FormRequest;

final class TwoFactorCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The controller checks the pending login in the session.
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:20'],
            'recovery' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.required' => Text::get(Portal::fromRequest($this)->lang('code_required')),
            'code.string' => Text::get(Portal::fromRequest($this)->lang('code_required')),
            'code.max' => Text::get(Portal::fromRequest($this)->lang('code_wrong')),
        ];
    }

    public function code(): string
    {
        return preg_replace('/\s+/', '', $this->string('code')->toString()) ?? '';
    }

    public function usesRecoveryCode(): bool
    {
        return $this->boolean('recovery');
    }
}
