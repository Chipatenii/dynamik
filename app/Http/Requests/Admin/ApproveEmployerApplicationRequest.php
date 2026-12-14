<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Support\LusakaTime;
use App\Support\Text;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use LogicException;

/**
 * Approving an employer application (P1-D4): the reviewer records the incorporation date
 * from the certificate (SYSTEM_DESIGN.md section 6.6).
 */
final class ApproveEmployerApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route needs the approve employers permission, checked again in the controller.
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'incorporation_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.LusakaTime::today()->toDateString()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'incorporation_date.required' => Text::get('admin.incorporation_date_required'),
            'incorporation_date.date_format' => Text::get('admin.date_format'),
            'incorporation_date.before_or_equal' => Text::get('admin.incorporation_date_future'),
        ];
    }

    public function incorporationDate(): CarbonImmutable
    {
        return LusakaTime::parseDate($this->string('incorporation_date')->toString()) ?? throw new LogicException('Validated above.');
    }
}
