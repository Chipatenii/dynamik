// Wording for the staff portal (PHASES.md P1-08 and P1-09). Not in CONTENT.md, so it awaits
// Innocent's approval. tests/Unit/AdminCopyTest.php lists every string here.

export const adminNavText = {
    label: 'Staff pages',
    home: 'Home',
    kyc: 'KYC review',
    staff: 'Staff accounts',
    activity: 'Activity log',
    sessions: 'Your sessions',
    logout: 'Log out',
};

export const staffLoginText = {
    heading: 'Staff login',
    emailLabel: 'Email address',
    passwordLabel: 'Password',
    button: 'Log in',
    forgotLink: 'Reset your password',
};

export const twoFactorText = {
    challengeHeading: 'Enter your code',
    challengeIntro: 'Open your authenticator app and enter the 6-digit code it shows for Dynamik.',
    codeLabel: 'Code',
    recoveryLabel: 'Recovery code',
    recoveryIntro: 'Enter one of the recovery codes you saved when you set up your app. Each code works once.',
    useRecovery: 'Use a recovery code',
    useApp: 'Use your authenticator app',
    challengeButton: 'Continue',
    setupHeading: 'Set up your authenticator app',
    setupIntro:
        'Staff accounts need a second step at every login. Scan this QR code with an authenticator app on your phone.',
    qrAlt: 'QR code to add your Dynamik staff account to an authenticator app',
    secretLabel: 'If you cannot scan the code, enter this key in the app instead',
    setupButton: 'Turn on two-step login',
    recoveryHeading: 'Save your recovery codes',
    recoveryCodesIntro:
        'Keep these codes somewhere safe. If you lose your phone, each code lets you log in once. You will not see them again.',
    recoveryContinue: 'Continue to the staff portal',
};

export const staffPasswordText = {
    requestHeading: 'Reset your password',
    requestIntro: 'Enter your staff email address and we will send you a link.',
    requestButton: 'Send link',
    resetHeading: 'Choose your password',
    passwordLabel: 'New password',
    passwordHelperStart: 'At least',
    passwordHelperEnd: 'characters, with letters and numbers',
    confirmLabel: 'Confirm new password',
    resetButton: 'Save password',
    backToLogin: 'Back to staff login',
};

export const adminHomeText = {
    heading: 'Staff portal',
    welcome: 'Logged in as',
    kycHeading: 'Documents waiting for review',
    kycButton: 'Review documents',
    noAccess: 'Your role has no pages here yet.',
};

export const kycReviewText = {
    queueHeading: 'KYC review',
    queueIntro: 'Borrowers whose documents are waiting for review, oldest first.',
    empty: 'No documents are waiting for review.',
    nameColumn: 'Name',
    phoneColumn: 'Mobile number',
    waitingColumn: 'Waiting since',
    pendingColumn: 'Files to review',
    actionColumn: 'Action',
    reviewLink: 'Review documents',
    previous: 'Previous page',
    next: 'Next page',
    nrcLabel: 'NRC number',
    nrcHidden: 'Shown to loan officers only',
    phoneLabel: 'Mobile number',
    statusLabel: 'KYC status',
    uploadedOn: 'Uploaded on',
    download: 'Download file',
    reasonLabel: 'Reason given to the borrower',
    accept: 'Accept file',
    reject: 'Do not accept file',
    rejectReasonLabel: 'Reason the borrower will see',
    rejectReasonHelper: 'Say what is wrong and what to upload instead.',
    confirmReject: 'Save reason',
    cancel: 'Cancel',
    approve: 'Approve documents',
    returnDocuments: 'Send back to borrower',
    finishIntro:
        'When every file is reviewed, approve the documents or send them back so the borrower can replace the files not accepted.',
    noFiles: 'No files uploaded.',
    backToQueue: 'Back to KYC review',
};

export const staffAdminText = {
    heading: 'Staff accounts',
    addButton: 'Add staff member',
    nameColumn: 'Name',
    emailColumn: 'Email address',
    roleColumn: 'Role',
    statusColumn: 'Status',
    actionColumn: 'Action',
    editLink: 'Edit',
    active: 'Active',
    disabled: 'Disabled',
    invited: 'Password not set',
    noTwoFactor: '2FA not set up',
    roles: {
        admin: 'Admin',
        loan_officer: 'Loan officer',
        accounts: 'Accounts',
        viewer: 'Viewer',
    },
    createHeading: 'Add staff member',
    editHeading: 'Edit staff member',
    nameLabel: 'Full name',
    emailLabel: 'Email address',
    emailHelper: 'We email a link to set their password. Nobody else ever sees it.',
    roleLabel: 'Role',
    activeLabel: 'Account is active',
    activeHelper: 'A disabled account is logged out at once and cannot log in.',
    createButton: 'Add staff member',
    saveButton: 'Save changes',
    sendLink: 'Send a new link',
    resetTwoFactor: 'Reset 2FA',
    resetTwoFactorHelper: 'For a staff member who lost their phone. They set up their app again at their next login.',
    backToList: 'Back to staff accounts',
};

export const sessionsText = {
    heading: 'Your sessions',
    intro: 'Every browser where you are logged in. End any session you do not recognise.',
    thisDevice: 'This browser',
    lastActive: 'Last active',
    ipAddress: 'IP address',
    endButton: 'End session',
    empty: 'No sessions found.',
};

export const activityText = {
    heading: 'Activity log',
    intro: 'Who changed what, with the values before and after.',
    whenColumn: 'When',
    whoColumn: 'Who',
    whatColumn: 'What changed',
    recordColumn: 'Record',
    ipColumn: 'IP address',
    system: 'System',
    before: 'Before',
    after: 'After',
    noValue: 'none',
    empty: 'Nothing has been recorded yet.',
};
