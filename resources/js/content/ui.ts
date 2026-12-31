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
    menu: 'Menu',
    estimate: 'Estimate your repayment',
    employerLogin: 'Employer login',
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

// The "Are you sure?" step before a decision in any portal (PHASES.md P1-R2, the client's
// request of 16 December 2026). {action} and {name} are filled in by the page. Approved by
// Innocent on 18 December 2026.
export const confirmText = {
    heading: 'Are you sure?',
    body: 'You are about to {action} for {name}.',
    bodyNoName: 'You are about to {action}.',
    final: 'This cannot be undone.',
    back: 'Go back',
};

// The warning before a portal signs its user out, and the note on the login page afterwards
// (PHASES.md P1-R3, SECURITY.md item 2). Approved by Innocent on 18 December 2026.
export const idleText = {
    heading: 'You will be signed out soon',
    body: 'For your security, you will be signed out in {minutes} minutes because there has been no activity.',
    stay: 'Stay signed in',
    signOut: 'Sign out',
    signedOut: 'You were signed out after {minutes} minutes without activity. Sign in again to continue.',
};

// The button inside every password field. Approved by Innocent on 29 December 2026.
export const passwordFieldText = {
    show: 'Show password',
    hide: 'Hide password',
};

// The same sentences as code_too_soon and code_too_many in lang/en/borrower.php, so the wait
// can count down on the page. tests/Unit/SiteContentTest.php checks that they match.
export const codeWaitText = {
    second: 'You can ask for a new code in {count} second.',
    seconds: 'You can ask for a new code in {count} seconds.',
    minute: 'Too many codes were sent. Try again in {count} minute.',
    minutes: 'Too many codes were sent. Try again in {count} minutes.',
};
