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
    // P1-R5, shown once email codes are switched on. Waiting for Innocent's approval.
    emailLabel: 'Email address',
    emailHelper: 'We send a code to this address to confirm it',
    // P1-C1. Approved by Innocent on 14 December 2026.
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
    // P1-R5. Waiting for Innocent's approval.
    emailHeading: 'Confirm your email address',
    confirmEmailButton: 'Confirm email address',
    alsoEmailed: 'We sent the same code to your email address. You can use either one.',
    resendButton: 'Send a new code',
    // Approved by Innocent on 29 December 2026.
    bothSent: 'We sent one code to your email address and another to your mobile number.',
    laterButton: 'Confirm later',
    smsPausedLater: 'We cannot send SMS right now. You can confirm your mobile number later.',
    smsPausedEmailed: 'We cannot send SMS right now. We sent your code to your email address.',
    // Approved by Innocent on 30 December 2026.
    whyConfirmPhone: 'Confirm your mobile number to get SMS updates and to log in with it.',
    // Already approved for the payout number, on 8 December 2026.
    changeNumber: 'Use a different number',
    // Shown only with APP_ENV=local and SMS_DRIVER=local-screen.
    localNotice: 'Local development. No SMS was sent. The code is',
};

// For accounts made before sign-up asked for an email address (P1-R5). Waiting for
// Innocent's approval.
export const addEmailText = {
    heading: 'Add your email address',
    intro: 'We now send your codes by SMS and by email. Add an email address to continue. You can also use it to log in.',
    button: 'Send code',
};

export const loginText = {
    heading: 'Log in',
    phoneLabel: 'Mobile number',
    // P1-R5, shown once email codes are switched on. Approved by Innocent on 29 December 2026.
    loginIdLabel: 'Login ID',
    loginIdPlaceholder: 'Email address or mobile number',
    passwordLabel: 'Password',
    button: 'Log in',
    forgotLink: 'Reset your password',
    noAccount: 'New to Dynamik?',
    registerLink: 'Create your account',
};

export const resetText = {
    requestHeading: 'Reset your password',
    requestIntro: 'Enter your mobile number and we will send you a code.',
    // P1-R5. Waiting for Innocent's approval.
    requestIntroEmail: 'Enter your mobile number or email address and we will send you a code.',
    requestButton: 'Send code',
    heading: 'Choose a new password',
    // Worded so the page never reveals whether a number has an account.
    sentTo: 'If this number is registered, we sent a 6-digit code to',
    // P1-R5. Waiting for Innocent's approval.
    sentToAccount:
        'If this account is registered, we sent a 6-digit code to its mobile number and confirmed email address. You entered',
    // The same sentence while SMS is not working. Approved by Innocent on 29 December 2026.
    smsPaused:
        'We cannot send SMS right now. If this account is registered, we sent a 6-digit code to its confirmed email address. You entered',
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
    // P2-12. The labels and the reminder are from CONTENT.md section 11. The rest was
    // approved by Innocent on 25 December 2026.
    balanceLabel: 'Outstanding balance',
    totalLabel: 'Total outstanding balance',
    nextLabel: 'Next repayment',
    lateLabel: 'Overdue repayment',
    dueOn: 'Due on',
    deductedOn: 'Deducted from your pay on',
    reminder: 'Your next repayment is {amount}, due on {date}.',
    waiting: 'We are waiting for your employer to tell us if your last repayment was deducted.',
    historyHeading: 'Repayment history',
    historyEmpty: 'You have not made any repayments yet.',
    dateColumn: 'Date',
    amountColumn: 'Amount',
    methodColumn: 'How it was paid',
    advanceColumn: 'Advance',
    channel: {
        mobile_money: 'Mobile money',
        bank_transfer: 'Bank transfer',
        employer_deduction: 'Deducted from your pay',
    },
    previous: 'Previous page',
    next: 'Next page',
    logout: 'Log out',
};

// The account panel on the dashboard (P1-07). Statuses from SYSTEM_DESIGN.md section 6.1.
// Approved by Innocent on 14 December 2026.
export const accountText = {
    heading: 'Your account',
    nameLabel: 'Name',
    phoneLabel: 'Mobile number',
    // P1-R5. Waiting for Innocent's approval.
    emailLabel: 'Email address',
    employerLabel: 'Employer',
    employeeNumberLabel: 'Employee number',
    reasonLabel: 'Reason',
    status: {
        pending_employer: 'Waiting for your employer',
        pending_lender: 'Being checked',
        active: 'Active',
        rejected: 'Not approved',
        suspended: 'Paused',
        // P2-17. Approved by Innocent on 24 December 2026.
        left: 'Left employer',
    },
    message: {
        pending_employer: 'We are waiting for your employer to confirm that you work there.',
        pending_lender: 'Your employer confirmed you. We are checking your documents.',
        active: 'Your account is active.',
        rejected: 'We could not open your account.',
        suspended: 'Your account is paused. Call us on +260 962 663 638 for help.',
        left: 'You no longer work for this employer, so you cannot borrow. You can still repay any advance you have.',
    },
};

// The steps to open an account, on the dashboard (P1-07 and P1-C1), in the order of
// SYSTEM_DESIGN.md section 6.1. Approved by Innocent on 14 December 2026.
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
// Approved by Innocent on 14 December 2026.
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
    // PHASES.md P1-C6. Approved by Innocent on 14 December 2026.
    payoutAccount: 'Your payout number',
};

// Offers, "Get paid" and the payout number (PHASES.md P1-C6). The charges labels and the
// offer note are from CONTENT.md section 11. The rest was approved by Innocent on 14 December 2026.
// Repay loan (PHASES.md P2-X2). The button is from BRAND_UI.md section 4. Approved by Innocent on 24 December 2026.
export const repayText = {
    button: 'Repay loan',
    heading: 'Repay loan',
    back: 'Your advance',
    intro: 'Choose how you want to repay. Nothing changes until we receive your money.',
    today: 'Amounts are for today,',
    fullHeading: 'Repay in full',
    fullIntro: 'You pay only for the days used.',
    fullTotal: 'Total to repay today',
    partHeading: 'Repay part',
    partIntroDirect: 'Pay any amount below the full amount. The rest stays due on the same date.',
    partIntroPayroll: 'Pay at least one monthly repayment. You then choose lower repayments or fewer months.',
    interestHeading: 'Pay interest only',
    interestIntro:
        'Pay the charges and a new application fee now. The amount you borrowed is then due one month later.',
    amountLabel: 'Amount you want to repay',
    show: 'Show amounts',
    charges: 'Service fee and interest',
    penalties: 'Late penalties',
    principal: 'Amount borrowed',
    fee: 'New application fee',
    total: 'You pay now',
    left: 'You still owe',
    nextDate: 'New due date',
    nextAmount: 'Due on that date',
    keep: 'Keep the same months',
    shorten: 'Repay in fewer months',
    repayment: 'Repayment',
    chooseFull: 'Choose full repayment',
    choosePart: 'Choose this amount',
    chooseKeep: 'Choose same months',
    chooseShorten: 'Choose fewer months',
    chooseInterest: 'Choose interest only',
    closed: "Your employer is preparing this month's deduction. You can repay early again from the day after payday.",
    // P2-E1. Approved by Innocent on 25 December 2026.
    waitingForEmployer:
        'We are waiting for your employer to tell us if your last repayment was deducted. You can repay early again after that.',
    requestHeading: 'Your choice',
    requested: {
        full: 'Repay in full',
        part: 'Repay part',
        interest_only: 'Pay interest only',
        keep_tenure: 'Repay part and keep the same months',
        shorten_tenure: 'Repay part and finish in fewer months',
    },
    requestedOn: 'Chosen on',
    howToPay:
        'Call Dynamik on +260 962 663 638 for the payment details. If you pay on a later day, the amount can change.',
    confirm: 'choose this repayment',
};

export const advanceText = {
    heading: 'Your advance',
    back: 'Your loans',
    listHeading: 'Your advances',
    open: 'View advance',
    status: {
        employer_review: 'Waiting for your employer',
        auto_check: 'Being checked',
        officer_review: 'Being checked',
        offered: 'Offer ready',
        accepted: 'Offer accepted',
        withdrawn: 'Offer turned down',
        expired: 'Offer expired',
        declined: 'Not approved',
        paying_out: 'Being paid',
        payout_failed: 'Payout failed',
        active: 'Paid',
        overdue: 'Overdue',
        repaid: 'Repaid',
    },
    month: 'month',
    months: 'months',
    repayOn: 'Repay on',
    // CONTENT.md section 11.
    amount: 'Amount you applied for',
    applicationFee: 'Application fee',
    youReceive: 'You receive',
    charges: 'Service fee and interest',
    monthlyRepayment: 'Monthly repayment',
    totalRepayment: 'Total repayment',
    firstRepaymentDate: 'First repayment date',
    offerNote:
        'Figures are final on the day you are paid. If you are paid on a later day, your charges are updated and we will send you the new amounts.',
    offerHeading: 'Your offer',
    repaymentDate: 'Repayment date',
    expires: 'Accept by',
    acceptIntro: 'To accept, we send you a 6-digit code.',
    sendCode: 'Send code',
    sendNewCode: 'Send a new code',
    codeLabel: 'Code',
    accept: 'Accept offer',
    reject: 'Turn down offer',
    getPaidHeading: 'Get paid',
    getPaidIntro: 'We send the money to your mobile money number.',
    getPaid: 'Get paid',
    numberEnding: 'Number ending in',
    // Approved by Innocent on 31 December 2026.
    payoutAccountNeeded: 'Add your mobile money number so we can pay you.',
    addNumber: 'Add your payout number',
    payingOut: 'We will send you a message when the money is paid. You do not need to request it again.',
    payoutFailed: 'We could not send your money. Check your payout number, then tap Get paid again.',
    declined: 'We could not approve this application. Contact us on +260 962 663 638 for more information.',
    reason: 'Reason',
    paidHeading: 'Your repayments',
    paidOn: 'Paid on',
    repaymentColumn: 'Repayment',
    // Shown once an advance is repaid. Approved by Innocent on 27 December 2026.
    totalRepaid: 'Total repaid',
    repaidOn: 'Date fully repaid',
    // PHASES.md P2-12 and P2-16. Approved by Innocent on 25 December 2026.
    documentsHeading: 'Your documents',
    statement: 'Download statement',
    closureLetter: 'Download closure letter',
};

// The application form (PHASES.md P2-04, P2-05 and P2-18). The button is from CONTENT.md
// section 11, the employer message from SYSTEM_DESIGN.md section 6.7. The rest was approved by
// Innocent on 24 December 2026.
export const applyText = {
    heading: 'Apply for a salary advance',
    unavailable: 'New applications are not available at the moment. Please contact your HR.',
    employerHeading: 'Your employer',
    employerLabel: 'Employer',
    paydayLabel: 'Payday',
    paydayStart: 'Day',
    paydayEnd: 'of each month',
    methodLabel: 'How you repay',
    payrollMethod: 'Your employer deducts each repayment from your salary on payday.',
    directMethod: 'You repay Dynamik directly by mobile money or bank transfer.',
    payHeading: 'Your pay',
    netPayLabel: 'Monthly net pay',
    netPayHelper: 'Your pay after tax and other deductions, as shown on your payslip',
    otherLoansLabel: 'Monthly repayments on other loans',
    otherLoansHelper: 'Enter 0 if you have none. Leave out your Dynamik advances',
    advanceHeading: 'Your advance',
    amountLabel: 'Amount',
    monthsLabel: 'Repayment period',
    month: 'month',
    months: 'months',
    dateLabel: 'Repayment date',
    documentsHeading: 'Your documents',
    // PHASES.md P2-19. Approved by Innocent on 29 December 2026.
    documentsIntro: 'Upload every file below. If you do not submit your application within 24 hours, we delete them.',
    documents: {
        payslip: {
            heading: 'Payslips',
            helper: 'Your payslips for the last 2 months, one file for each month.',
            button: 'Upload payslip',
        },
        bank_statement: {
            heading: 'Bank statements',
            helper: 'Your bank statements for the last 2 months, in 1 or 2 files.',
            button: 'Upload bank statement',
        },
        pre_approval_form: {
            heading: 'Employment confirmation letter or pre-approval form',
            helper: 'The signed letter or form from your employer, as one file.',
            button: 'Upload letter or form',
        },
    },
    calculate: 'Calculate charges',
    chargesHeading: 'Your charges',
    chargesNote: 'These figures are for a payout today. Your offer will show the charges you accept.',
    submit: 'Submit application',
    failed: 'We could not work out the charges. Try again in a minute.',
};

export const payoutAccountText = {
    heading: 'Your payout number',
    intro: 'We pay your advances to this mobile money number. It must be registered in your own name.',
    current: 'Your number',
    none: 'You have not added a number yet.',
    state: { matches: 'Checked', different: 'Not in your name' },
    // Approved by Innocent on 31 December 2026.
    differentHelp: 'This number is not registered in your name. Add a number in your own name to get paid.',
    formHeading: 'Add a number',
    changeHeading: 'Use a different number',
    providerLabel: 'Mobile money provider',
    providerPlaceholder: 'Choose a provider',
    provider: { mtn: 'MTN', airtel: 'Airtel', zamtel: 'Zamtel' },
    numberLabel: 'Mobile money number',
    numberHelper: 'A Zambian number that starts with 07 or 09',
    save: 'Save number',
};

// Completes "You are about to ..." in the "Are you sure?" step before rejecting an offer
// (PHASES.md P1-R2). Approved by Innocent on 18 December 2026.
export const offerConfirmText = {
    reject: 'reject this offer',
};

export const payoutText = {
    locked: 'You can change your number once the current payout is complete.',
    confirm: 'Review your payout',
    action: 'request this payout',
    request: 'Request payout',
    check: 'Check payout status',
    unknown: 'We could not confirm your request. Check the status before trying again.',
    pending: 'Payout requested',
    accepted: 'Offer accepted',
    paid: 'Paid',
    finalDate: 'Final repayment date',
    employer: 'Your employer needs to confirm your details. We will let you know when there is an update.',
    review: 'Dynamik is checking your request. You do not need to do anything yet.',
    blocked: 'You cannot request a payout while your account is inactive.',
    offer: 'Review offer',
    breakdown: 'Fees and repayment dates',
    destination: 'Send to',
    waiting: 'Dynamik will check that the number is in your name before sending the money.',
};
