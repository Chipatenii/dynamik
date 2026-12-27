<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Domain\Reporting\Data\ReportFilters;
use App\Domain\Reporting\Enums\ReportType;
use App\Support\LusakaTime;
use App\Support\Text;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The filters on a staff report (PHASES.md P2-14).
 */
final class ReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route's permission and the controller's Gate check decide who may see it.
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'string', 'date_format:Y-m-d'],
            'to' => ['nullable', 'string', 'date_format:Y-m-d', 'after_or_equal:from'],
            'employer' => ['nullable', 'integer', 'exists:employers,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'to.after_or_equal' => Text::get('reports.dates_order'),
            'from.*' => Text::get('admin.date_format'),
            'to.*' => Text::get('admin.date_format'),
            'employer.*' => Text::get('reports.employer_unknown'),
        ];
    }

    /**
     * Without dates, a report starts on this month so far, and arrears on everything late.
     */
    public function filters(ReportType $type): ReportFilters
    {
        $from = $this->day('from');
        $to = $this->day('to');

        if ($type !== ReportType::Arrears) {
            $to ??= LusakaTime::today();
            $from ??= $to->startOfMonth();
        }

        return new ReportFilters($type, $from, $to, $this->filled('employer') ? $this->integer('employer') : null);
    }

    // Back to the report without its filters, never to the same bad address again.
    protected function getRedirectUrl(): string
    {
        $report = $this->route('report');

        return route('admin.reports.index', is_string($report) ? ['report' => $report] : []);
    }

    private function day(string $field): ?CarbonImmutable
    {
        return $this->filled($field) ? LusakaTime::parseDate($this->string($field)->toString()) : null;
    }
}
