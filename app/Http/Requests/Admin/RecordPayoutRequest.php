<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Support\LusakaTime;
use App\Support\Text;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use LogicException;

/**
 * Accounts record a manual payout: the provider's reference and the day the money was sent.
 */
final class RecordPayoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'reference' => ['required', 'string', 'max:64'],
            'paid_on' => ['required', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reference.required' => Text::get('admin.reference_required'),
            'reference.string' => Text::get('admin.reference_required'),
            'reference.max' => Text::get('admin.reference_too_long'),
            'paid_on.required' => Text::get('admin.paid_on_required'),
            'paid_on.date_format' => Text::get('admin.date_format'),
        ];
    }

    public function reference(): string
    {
        return trim($this->string('reference')->toString());
    }

    public function paidOn(): CarbonImmutable
    {
        return LusakaTime::parseDate($this->string('paid_on')->toString()) ?? throw new LogicException('Validated above.');
    }
}
