<?php

declare(strict_types=1);

namespace App\Domain\Employers\Enums;

/**
 * Whether an employer's staff are on fixed-term contracts that cap repayment dates. The
 * exact rule is still open (SYSTEM_DESIGN.md section 10, question 4), so Phase 1 only
 * records it. Applications in Phase 2 apply it once Innocent confirms the rule.
 */
enum ContractExpiryRule: string
{
    case NotApplicable = 'not_applicable';
    case BeforeContractEnd = 'before_contract_end';
}
