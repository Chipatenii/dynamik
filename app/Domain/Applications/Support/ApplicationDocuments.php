<?php

declare(strict_types=1);

namespace App\Domain\Applications\Support;

use App\Domain\Applications\Enums\AdvanceDocumentType;
use App\Domain\Applications\Models\AdvanceDocument;
use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Models\Borrower;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Config;

/**
 * Which documents an application needs (SYSTEM_DESIGN.md section 6.8): the ones ticked for
 * the borrower's employer, with the number of files in config/advances.php.
 */
final class ApplicationDocuments
{
    /**
     * @return list<AdvanceDocumentType>
     */
    public static function requiredBy(Employer $employer): array
    {
        return array_values(array_filter(AdvanceDocumentType::cases(), static fn (AdvanceDocumentType $type): bool => match ($type) {
            AdvanceDocumentType::Payslip => $employer->payslips_required,
            AdvanceDocumentType::BankStatement => $employer->bank_statements_required,
            AdvanceDocumentType::PreApprovalForm => $employer->pre_approval_form_required,
        }));
    }

    public static function min(AdvanceDocumentType $type): int
    {
        return Config::integer("advances.documents.{$type->value}.min");
    }

    public static function max(AdvanceDocumentType $type): int
    {
        return Config::integer("advances.documents.{$type->value}.max");
    }

    /**
     * The borrower's files for an application they have not submitted yet, oldest first.
     *
     * @return Builder<AdvanceDocument>
     */
    public static function waiting(Borrower $borrower): Builder
    {
        return AdvanceDocument::query()->where('borrower_id', $borrower->id)->whereNull('advance_id')->orderBy('id');
    }
}
