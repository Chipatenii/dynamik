<?php

declare(strict_types=1);

// What an employer accepts when it approves an advance (PHASES.md P2-X1). DRAFT, not yet
// approved by the client. Any change to this wording needs a new advances.undertaking_version,
// so each approval shows which wording was accepted. tests/Feature/Employer/AdvanceReviewTest.php checks this.

return [

    'general' => 'On behalf of the employer, I confirm that the information I have given about this employee is correct and that I am allowed to approve this request. We will tell Dynamik if the employee leaves.',
    'payroll' => 'We will deduct each repayment from the employee\'s salary on payday and pay Dynamik within :days days of payday. If the employee leaves, we will recover what is owed from their final pay, including any leave pay or gratuity.',

];
