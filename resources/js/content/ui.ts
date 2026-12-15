// Interface wording that is not in CONTENT.md. tests/Unit/SiteContentTest.php lists
// every string allowed here, so new wording has to be added there on purpose.

// Approved by Innocent on 24 November 2026.
// "Indicative only" comes from PHASES.md (note on P1-04).
export const estimatorText = {
    heading: 'Loan estimator',
    amountLabel: 'Amount',
    currency: 'ZMW',
    dateLabel: 'Repayment date',
    // P1-C3. Approved by Innocent on 14 December 2026.
    tenureLabel: 'Repayment period',
    month: 'month',
    months: 'months',
    paydayLabel: 'Your payday',
    paydayChoose: 'Choose a day',
    paydayHelper: 'The day of the month your salary is paid',
    button: 'Calculate charges',
    indicative: 'Indicative only',
    failed: 'We could not work out the charges. Try again in a minute.',
};

// Navigation and accessibility labels for the site layout. Approved by Innocent on 24 November 2026.
export const layoutText = {
    skipLink: 'Skip to main content',
    // Approved by Innocent on 24 November 2026.
    openMenu: 'Open menu',
    closeMenu: 'Close menu',
    statusFilter: 'Status',
    closeFilters: 'Close filters',
    // The header's loans group and button, from Innocent on 2 December 2026.
    loanTypes: 'Our loans',
    apply: 'Apply',
    mainNavigation: 'Main',
    footerNavigation: 'Footer',
};

export const comparisonText = {
    estimate: 'Estimate charges',
    payroll: 'Payroll',
    direct: 'Direct settlement',
    individual: 'Individual',
    business: 'Business',
    view: 'View required documents',
    close: 'Close list',
};

export const employerGroups = {
    people: 'Employees',
    hr: 'Human resources',
};

export const lendingQuestions = {
    assessment: 'How do you assess my application?',
    identity: 'How do you check my identity?',
    data: 'How do you handle my information?',
    collections: 'How do you keep collections fair?',
};
