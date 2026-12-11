<?php

declare(strict_types=1);

namespace App\Domain\Employers\Enums;

/**
 * Retired on 11 December 2026 (Innocent): the contract rule now reads the end date the
 * employer gives when reviewing each advance (SYSTEM_DESIGN.md section 6.3), so nothing reads
 * or sets this per-employer setting. The column and this enum stay until a later tidy-up.
 */
enum ContractExpiryRule: string
{
    case NotApplicable = 'not_applicable';
    case BeforeContractEnd = 'before_contract_end';
}
