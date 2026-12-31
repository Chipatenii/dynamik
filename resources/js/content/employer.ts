// Wording for the employer portal (PHASES.md P1-X2 and P1-C1). Not in CONTENT.md. Approved by
// Innocent on 14 December 2026. tests/Unit/PortalCopyTest.php lists every string here.

export const employerNavText = {
    label: 'Employer pages',
    home: 'Home',
    employees: 'Employees',
    // PHASES.md P1-X2 and P1-C5. Approved by Innocent on 14 December 2026.
    deductions: 'Deductions',
    // PHASES.md P2-X1. Approved by Innocent on 24 December 2026.
    advances: 'Advance requests',
    // Employer self-registration (DYN-CR-002). Approved by Innocent on 14 December 2026.
    application: 'Your application',
    logout: 'Log out',
};

export const employerHomeText = {
    none: 'There is nothing waiting in this list.',
    attention: 'Needs your attention',
    review: 'Review request',
    clear: 'There are no requests, employees or deductions waiting for you.',
    deductionHelp: 'Check the payroll list and confirm what was deducted for each employee.',
    heading: 'Employer portal',
    waitingHeading: 'New employees waiting for you',
    waitingButton: 'Confirm new employees',
    employeesHeading: 'Your staff registered with Dynamik',
    // Added with the fuller home page on 3 December 2026. Approved by Innocent on 14 December 2026.
    requestsHeading: 'Advance requests waiting for you',
    seeRequests: 'See advance requests',
    // P2-E1. Approved by Innocent on 25 December 2026.
    deductionsHeading: 'Deductions to answer',
    seeDeductions: 'See deductions',
    seeAllWaiting: 'See all waiting employees',
    total: 'Total',
    contactHeading: 'Contact Dynamik',
    contactText: 'For help with the portal, call or email us.',
};

export const employeesText = {
    heading: 'Employees',
    intro: 'Staff who registered with Dynamik and named you as their employer. Confirm only people who work for you.',
    showWaiting: 'Waiting for you',
    showAll: 'All employees',
    empty: 'Nobody is waiting for your confirmation.',
    emptyAll: 'None of your staff have registered yet.',
    nameColumn: 'Name',
    numberColumn: 'Employee number',
    registeredColumn: 'Registered on',
    statusColumn: 'Status',
    actionColumn: 'Action',
    confirm: 'Confirm employee',
    // P2-17. Approved by Innocent on 24 December 2026.
    markLeft: 'Mark as left',
    leftReasonLabel: 'Why this employee left',
    // Starts with a verb, like the Confirm employee button beside it (BRAND_UI.md section 8).
    reject: 'Reject employee',
    reasonLabel: 'Reason Dynamik and the borrower will see',
    reasonHelper: 'For example, no one with this name or employee number works here.',
    saveReason: 'Save reason',
    cancel: 'Cancel',
    previous: 'Previous page',
    next: 'Next page',
    status: {
        pending_employer: 'Waiting for you',
        pending_lender: 'Confirmed by you',
        active: 'Active',
        rejected: 'Not confirmed',
        suspended: 'Paused',
        // P2-17. Approved by Innocent on 24 December 2026.
        left: 'Left',
    },
};

// Advance schedules (PHASES.md P1-X2 and P1-C5). Approved by Innocent on 14 December 2026.
export const deductionsText = {
    heading: 'Deductions',
    intro: "What to deduct from your staff's pay for their Dynamik advances.",
    listsHeading: 'Deduction lists',
    listsIntro: "A payday's list is ready once its cut-off has passed. Deduct these amounts on that payday.",
    listsEmpty: 'No deduction lists yet.',
    payday: 'Payday',
    total: 'Total',
    // Telling Dynamik who was deducted (PHASES.md P2-E1 and P2-E2). Approved by Innocent on 25 December 2026.
    owedLabel: 'You owe Dynamik',
    owedIntro: 'What you told us you deducted and have not paid to Dynamik yet.',
    answerIntro: 'Tell us who was deducted. Only Dynamik can change an answer after you give it.',
    answerColumn: 'Deducted from pay',
    answer: { waiting: 'Waiting for you', deducted: 'Deducted', missed: 'Not deducted' },
    confirm: 'Mark as deducted',
    missed: 'Mark as not deducted',
    missedReasonLabel: 'Why it was not deducted',
    confirmRemaining: 'Mark everyone waiting as deducted',
    cancel: 'Cancel',
    upcomingHeading: 'Coming up',
    upcomingIntro: 'Deductions on later paydays. They join the list for their payday once its cut-off has passed.',
    upcomingEmpty: 'No deductions are coming up.',
    nameColumn: 'Name',
    numberColumn: 'Employee number',
    instalmentColumn: 'Instalment',
    dueColumn: 'Payday',
    amountColumn: 'Amount',
    of: 'of',
};

// Paying Dynamik for a payday's deductions, and a hold (PHASES.md P2-E3 and P2-E5). Approved by
// Innocent on 25 December 2026.
export const employerPaymentText = {
    heading: 'Payment to Dynamik',
    owedLabel: 'Still owed for this payday',
    creditLabel: 'Paid above what you owe',
    receivedOn: 'Received on',
    payBy: 'Pay the full amount in one payment by {date}, then upload the proof of payment.',
    proofWaiting: 'You uploaded a proof of payment on {date}. Dynamik is checking it.',
    proofLabel: 'Proof of payment',
    uploadButton: 'Upload proof of payment',
    replaceButton: 'Replace proof of payment',
    onHold: 'Your company is on hold because a payment to Dynamik is late. Your staff cannot apply for new advances. Existing advances and deductions carry on.',
};

// Completes "You are about to ..." in the "Are you sure?" step before confirming or
// rejecting an employee (PHASES.md P1-R2). Approved by Innocent on 18 December 2026.
export const employeeConfirmText = {
    markLeft: 'mark this person as having left your company',
    // P2-E1. Approved by Innocent on 25 December 2026.
    deducted: 'mark the repayment as deducted',
    missed: 'mark the repayment as not deducted',
    deductedRemaining: 'mark everyone still waiting as deducted',
    confirm: 'confirm employment',
    reject: 'reject the registration',
};

// Reviewing the staff's advances (PHASES.md P2-X1). Approved by Innocent on 24 December 2026. The
// undertaking itself is in lang/en/undertaking.php.
export const advanceRequestsText = {
    heading: 'Advance requests',
    intro: 'Staff who applied for a Dynamik advance. Check each request, then approve or decline it.',
    showWaiting: 'Waiting for you',
    showAll: 'All requests',
    empty: 'No requests are waiting for you.',
    emptyAll: 'None of your staff have applied yet.',
    review: 'Review request',
    view: 'View request',
    back: 'Back to advance requests',
    previous: 'Previous page',
    next: 'Next page',
    numberLabel: 'Employee number',
    amountLabel: 'Amount applied for',
    appliedLabel: 'Applied on',
    periodLabel: 'Repayment period',
    month: 'month',
    months: 'months',
    repaymentDateLabel: 'Repayment date',
    methodLabel: 'How it is repaid',
    payroll: 'Payroll deduction',
    direct: 'Paid directly by the employee',
    outcome: {
        waiting: 'Waiting for you',
        approved: 'Approved by you',
        declined: 'Declined by you',
    },
    reasonLabel: 'Reason given',
    requestHeading: 'Request',
    documentsHeading: 'Documents',
    // PHASES.md P2-19. Approved by Innocent on 29 December 2026.
    documentsEmpty: 'There are no documents for you to check.',
    documents: {
        payslip: 'Download payslip',
        pre_approval_form: 'Download letter or form',
    },
    declaredNetPayLabel: 'Net pay the employee declared',
    answersHeading: 'Confirm the details',
    answersIntro: 'Dynamik uses your answers to check the request, so compare them with your payroll records.',
    onPayrollLabel: 'This person is on our payroll',
    onPayrollHelper: 'If they are not, decline the request',
    netPayLabel: 'Monthly net pay',
    netPayHelper: 'Pay after tax and other deductions. Correct it if the employee entered the wrong amount',
    probationLabel: 'Has the employee finished probation?',
    yes: 'Yes',
    no: 'No',
    contractLabel: 'Type of contract',
    permanent: 'Permanent',
    fixedTerm: 'Fixed term',
    contractEndLabel: 'Contract end date',
    choose: 'Choose an answer',
    undertakingHeading: 'Your undertaking',
    undertakingLabel: 'I accept this undertaking',
    undertakingHelper: 'Your name and the date are kept with your approval',
    notOpen: 'Requests cannot be approved yet. Contact Dynamik if you need help.',
    approve: 'Approve request',
    declineHeading: 'Decline this request',
    declineIntro: 'The employee will see the reason you give. This cannot be undone.',
    decline: 'Decline request',
    declineReasonLabel: 'Reason Dynamik and the borrower will see',
    cancel: 'Cancel',
    confirmApprove: 'approve the advance request',
    confirmDecline: 'decline the advance request',
};
