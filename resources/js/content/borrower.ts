// Wording for the borrower sign-up and login screens (PHASES.md P1-05). Not in
// CONTENT.md. Approved by Innocent on 24 November 2026.
// tests/Unit/BorrowerCopyTest.php lists every string here.

export const registerText = {
    heading: 'Create your account',
    nameLabel: 'Full name',
    nrcLabel: 'NRC number',
    nrcHelper: 'In the format 123456/78/9',
    phoneLabel: 'Mobile number',
    phoneHelper: 'We send a code to this number to confirm it',
    // P1-C1. Awaiting Innocent's approval.
    employerLabel: 'Employer',
    employerChoose: 'Choose your employer',
    employerHelper: 'Your employer confirms that you work for them before we open your account',
    employeeNumberLabel: 'Employee number',
    employeeNumberHelper: 'Your staff number at work',
    passwordLabel: 'Password',
    passwordHelperStart: 'At least',
    passwordHelperEnd: 'characters, with letters and numbers',
    confirmLabel: 'Confirm password',
    // CONTENT.md section 6 button.
    button: 'Create your account',
    haveAccount: 'Already registered?',
    loginLink: 'Log in',
};

export const verifyText = {
    phoneHeading: 'Confirm your mobile number',
    deviceHeading: "Confirm it's you",
    newDevice: 'This device is new to us.',
    sentTo: 'We sent a 6-digit code to',
    codeLabel: 'Code',
    confirmPhoneButton: 'Confirm mobile number',
    confirmDeviceButton: 'Log in',
    resendButton: 'Send a new code',
    // Shown only with APP_ENV=local and SMS_DRIVER=local-screen.
    localNotice: 'Local development. No SMS was sent. The code is',
};

export const loginText = {
    heading: 'Log in',
    phoneLabel: 'Mobile number',
    passwordLabel: 'Password',
    button: 'Log in',
    forgotLink: 'Reset your password',
    noAccount: 'New to Dynamik?',
    registerLink: 'Create your account',
};

export const resetText = {
    requestHeading: 'Reset your password',
    requestIntro: 'Enter your mobile number and we will send you a code.',
    requestButton: 'Send code',
    heading: 'Choose a new password',
    // Worded so the page never reveals whether a number has an account.
    sentTo: 'If this number is registered, we sent a 6-digit code to',
    codeLabel: 'Code',
    passwordLabel: 'New password',
    confirmLabel: 'Confirm new password',
    button: 'Change password',
};

export const dashboardText = {
    // CONTENT.md section 11.
    heading: 'Your loans',
    // CONTENT.md section 11.
    empty: 'You have no active advances.',
    logout: 'Log out',
};

// The account panel on the dashboard (P1-07). Statuses from SYSTEM_DESIGN.md section 6.1.
// Awaiting Innocent's approval.
export const accountText = {
    heading: 'Your account',
    nameLabel: 'Name',
    phoneLabel: 'Mobile number',
    employerLabel: 'Employer',
    employeeNumberLabel: 'Employee number',
    reasonLabel: 'Reason',
    status: {
        pending_employer: 'Waiting for your employer',
        pending_lender: 'Being checked',
        active: 'Active',
        rejected: 'Not approved',
        suspended: 'Paused',
    },
    message: {
        pending_employer: 'We are waiting for your employer to confirm that you work there.',
        pending_lender: 'Your employer confirmed you. We are checking your documents.',
        active: 'Your account is active.',
        rejected: 'We could not open your account.',
        suspended: 'Your account is paused. Call us on +260 962 663 638 for help.',
    },
};

// The steps to open an account, on the dashboard (P1-07 and P1-C1), in the order of
// SYSTEM_DESIGN.md section 6.1. Awaiting Innocent's approval.
export const setupText = {
    heading: 'Opening your account',
    steps: {
        account: 'Create your account',
        documents: 'Upload your documents',
        employer: 'Your employer confirms you',
        lender: 'Dynamik checks your documents',
    },
    state: {
        done: 'Done',
        todo: 'To do',
        waiting: 'Waiting',
        later: 'Not started',
    },
    doneOn: 'Done on',
};

// The contact panel on the dashboard. The numbers and email come from CONTENT.md section 10.
// Awaiting Innocent's approval.
export const helpText = {
    heading: 'Need help',
    text: 'Call or email us.',
};

// The links in the borrower portal header.
export const portalNavText = {
    label: 'Your account pages',
    // CONTENT.md section 11.
    loans: 'Your loans',
    documents: 'Your documents',
};
