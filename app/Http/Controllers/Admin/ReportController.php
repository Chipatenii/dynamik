<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Reporting\Actions\LogReportDownload;
use App\Domain\Reporting\Data\Report;
use App\Domain\Reporting\Data\ReportFilters;
use App\Domain\Reporting\Enums\ReportType;
use App\Domain\Reporting\Exports\ReportWorkbook;
use App\Domain\Reporting\Support\Reports;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReportRequest;
use App\Http\Support\CurrentStaff;
use App\Http\Support\ReportView;
use App\Support\LusakaTime;
use App\Support\PdfDocument;
use App\Support\Text;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use stdClass;

/**
 * The four staff reports on screen, and as Excel and PDF files (PHASES.md P2-14).
 */
final class ReportController extends Controller
{
    public function index(ReportRequest $request, string $report = ReportType::Disbursements->value): Response
    {
        Gate::authorize(StaffPermission::ViewReports->value);

        $type = self::type($report);
        $built = Reports::build($request->filters($type));
        $rows = $built->rows->paginate(Config::integer('reports.per_page'), ['*'], 'page', null, $built->count)->withQueryString();

        return Inertia::render('admin/reports', [
            'report' => $type->value,
            'reports' => array_map(static fn (ReportType $each): array => ['value' => $each->value, 'label' => Text::get("reports.{$each->value}_tab")], ReportType::cases()),
            'heading' => Text::get("reports.{$type->value}_heading"),
            'intro' => Text::get("reports.{$type->value}_intro"),
            'filters' => self::query($built->filters),
            'employers' => Employer::query()->orderBy('name')->orderBy('id')->get(['id', 'name'])
                ->map(static fn (Employer $employer): array => ['value' => (string) $employer->id, 'label' => $employer->name])->all(),
            'columns' => ReportView::columns($built),
            'totals' => ReportView::totals($built),
            'rows' => $rows->through(static fn (stdClass $row): array => ReportView::row($built, $row)),
            // Null when there are too many rows for that kind of file.
            'downloads' => [
                'excel' => self::downloadUrl($built, 'excel'),
                'pdf' => self::downloadUrl($built, 'pdf'),
            ],
        ]);
    }

    public function download(ReportRequest $request, string $report, string $format, LogReportDownload $log): HttpResponse
    {
        Gate::authorize(StaffPermission::ViewReports->value);

        $type = self::type($report);
        abort_unless(in_array($format, ['excel', 'pdf'], true), 404);
        $built = Reports::build($request->filters($type));
        // The page shows no link then.
        abort_unless(self::fits($built, $format), 422);

        $name = "dynamik-{$type->value}-".LusakaTime::today()->toDateString();
        $facts = ReportView::facts($built);
        $file = $format === 'excel'
            ? new HttpResponse(Excel::raw(new ReportWorkbook($built, $facts), ExcelFormat::XLSX), 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => "attachment; filename=\"{$name}.xlsx\"",
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ])
            : PdfDocument::download('pdf.report', [
                'title' => Text::get("reports.{$type->value}_heading"),
                'date' => LusakaTime::formatForText(LusakaTime::today()),
                'facts' => [...$facts, ...array_column(ReportView::totals($built), 'value', 'label')],
                'columns' => ReportView::columns($built),
                'rows' => $built->rows->get()->map(static fn (stdClass $row): array => ReportView::row($built, $row))->all(),
            ], "{$name}.pdf", landscape: true);

        $log->handle($built, CurrentStaff::user($request), $format);

        return $file;
    }

    private static function type(string $report): ReportType
    {
        return ReportType::tryFrom($report) ?? abort(404);
    }

    private static function fits(Report $report, string $format): bool
    {
        return $report->count <= Config::integer("reports.max_rows.{$format}");
    }

    private static function downloadUrl(Report $report, string $format): ?string
    {
        return self::fits($report, $format)
            ? route('admin.reports.download', ['report' => $report->filters->type->value, 'format' => $format, ...array_filter(self::query($report->filters), static fn (string $value): bool => $value !== '')])
            : null;
    }

    /**
     * @return array{from: string, to: string, employer: string}
     */
    private static function query(ReportFilters $filters): array
    {
        return [
            'from' => $filters->from?->toDateString() ?? '',
            'to' => $filters->to?->toDateString() ?? '',
            'employer' => (string) $filters->employerId,
        ];
    }
}
