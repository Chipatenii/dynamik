// Wording for the employer portal (PHASES.md P1-X2 and P1-C1). Not in CONTENT.md. Approved by
// Innocent on 14 December 2026. tests/Unit/PortalCopyTest.php lists every string here.

export const employerNavText = {
    label: 'Employer pages',
    home: 'Home',
    employees: 'Employees',
    // PHASES.md P1-X2 and P1-C5. Approved by Innocent on 14 December 2026.
    deductions: 'Deductions',
    // Employer self-registration (DYN-CR-002). Approved by Innocent on 14 December 2026.
    application: 'Your application',
    logout: 'Log out',
};

export const employerHomeText = {
    heading: 'Employer portal',
    waitingHeading: 'New employees waiting for you',
    waitingButton: 'Confirm new employees',
    employeesHeading: 'Your staff registered with Dynamik',
    // Added with the fuller home page on 3 December 2026. Approved by Innocent on 14 December 2026.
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

// Completes "You are about to ..." in the "Are you sure?" step before confirming or
// rejecting an employee (PHASES.md P1-R2). Approved by Innocent on 18 December 2026.
export const employeeConfirmText = {
    confirm: 'confirm employment',
    reject: 'reject the registration',
};
