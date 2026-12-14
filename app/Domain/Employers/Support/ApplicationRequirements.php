<?php

declare(strict_types=1);

namespace App\Domain\Employers\Support;

use App\Domain\Employers\Enums\EmployerDocumentType;
use App\Domain\Employers\Models\EmployerApplication;
use App\Domain\Kyc\Enums\DocumentReviewStatus;
use Illuminate\Support\Facades\Config;

/**
 * What a complete application needs (SYSTEM_DESIGN.md section 6.6): every compulsory answer,
 * the staff split adding up to the total, and enough files of each document. Preferences
 * are not marked compulsory in the design, so they may be left empty.
 */
final class ApplicationRequirements
{
    /**
     * @var list<string>
     */
    public const REQUIRED_ANSWERS = [
        'legal_name', 'pacra_number', 'tpin', 'business_line', 'physical_address', 'official_email',
        'hr_name', 'hr_job_title', 'hr_phone', 'hr_email', 'payroll_name', 'payroll_job_title', 'payroll_phone', 'payroll_email',
        'total_employees', 'permanent_employees', 'fixed_term_employees', 'casual_employees', 'average_gross_payroll_ngwee', 'pay_day',
    ];

    public static function min(EmployerDocumentType $type): int
    {
        return Config::integer("employers.documents.{$type->value}.min");
    }

    public static function max(EmployerDocumentType $type): int
    {
        return Config::integer("employers.documents.{$type->value}.max");
    }

    /**
     * Files that count towards each document: every file not rejected, so a rejected file
     * can be replaced.
     *
     * @return array<string, int>
     */
    public static function counts(EmployerApplication $application): array
    {
        $counts = array_fill_keys(array_map(static fn (EmployerDocumentType $type): string => $type->value, EmployerDocumentType::cases()), 0);

        $rows = $application->documents()->toBase()
            ->where('review_status', '!=', DocumentReviewStatus::Rejected->value)
            ->selectRaw('type, count(*) as total')
            ->groupBy('type')
            ->get();

        foreach ($rows as $row) {
            if (is_string($row->type) && is_numeric($row->total) && array_key_exists($row->type, $counts)) {
                $counts[$row->type] = (int) $row->total;
            }
        }

        return $counts;
    }

    /**
     * Everything still missing, as answer names and document types, so the form can say what to do.
     *
     * @return array{answers: list<string>, documents: list<string>, staffSplit: bool}
     */
    public static function missing(EmployerApplication $application): array
    {
        $answers = array_values(array_filter(self::REQUIRED_ANSWERS, static function (string $field) use ($application): bool {
            $value = $application->getAttribute($field);

            return $value === null || $value === '';
        }));

        $counts = self::counts($application);
        $documents = [];

        foreach (EmployerDocumentType::cases() as $type) {
            if ($counts[$type->value] < self::min($type)) {
                $documents[] = $type->value;
            }
        }

        $split = [$application->permanent_employees, $application->fixed_term_employees, $application->casual_employees];
        $staffSplit = $application->total_employees !== null && ! in_array(null, $split, true)
            && array_sum($split) !== $application->total_employees;

        return ['answers' => $answers, 'documents' => $documents, 'staffSplit' => $staffSplit];
    }

    public static function isComplete(EmployerApplication $application): bool
    {
        $missing = self::missing($application);

        return $missing['answers'] === [] && $missing['documents'] === [] && ! $missing['staffSplit'];
    }
}
