// Wording for the staff side of employer applications and their set-up (DYN-CR-002, PHASES.md
// P1-D4 and P1-D5). Not in CONTENT.md. Approved by Innocent on 14 December 2026.
// tests/Unit/AdminEmployerApplicationsCopyTest.php lists every string here.

export const employerApplicationsText = {
    heading: 'Employer applications',
    intro: 'Companies that applied to become partner employers, oldest first. The CEO and the COO decide on them.',
    status: {
        submitted: 'Waiting for a decision',
        changes_requested: 'Sent back for changes',
        approved: 'Approved',
        rejected: 'Rejected',
    },
    empty: 'No applications here.',
    companyColumn: 'Company',
    pacraColumn: 'PACRA number',
    employeesColumn: 'Employees',
    submittedColumn: 'Sent on',
    decidedColumn: 'Decided on',
    actionColumn: 'Action',
    openLink: 'Open application',
    previous: 'Previous page',
    next: 'Next page',
    backToList: 'Back to employer applications',
    statusLabel: 'Status',
    submittedOnLabel: 'Sent on',
    decidedOnLabel: 'Decided on',
    reviewerLabel: 'Decided by',
    reasonLabel: 'Reason given to the applicant',
    incorporationLabel: 'Incorporation date',
    applicantLabel: 'Applied as',
    applicantRoles: {
        hr: 'The HR contact',
        payroll: 'The payroll contact',
    },
    // Beside the applicant's mobile number. Approved by Innocent on 30 December 2026.
    phoneNotConfirmed: 'Not confirmed',
    staffSplitWrong: 'The staff numbers do not add up to the total number of employees.',
    notGiven: 'Not given',
    noFiles: 'No files uploaded.',
    reviewReasonLabel: 'Reason the applicant will see',
    reviewReasonHelper: 'Say what is wrong and what to upload instead.',
    decisionHeading: 'Decision',
    decisionIntro:
        'Accept or do not accept every file first. You can approve once every file is accepted and nothing is missing.',
    incorporationDateLabel: 'Incorporation date from the certificate',
    approveButton: 'Approve application',
    requestChangesIntro: 'Send the application back so the applicant can change their answers or replace files.',
    requestChangesButton: 'Request changes',
    sendBackButton: 'Send back for changes',
    rejectIntro: 'Turn the application down. This cannot be undone.',
    rejectButton: 'Reject application',
    viewOnly: 'Only the CEO and the COO can review files and decide.',
    setUpIntro: 'Set up the employer to give its contacts the employer portal.',
    setUpButton: 'Set up employer',
    openEmployer: 'Open employer',
};

// Setting up the employer of an approved application (PHASES.md P1-D5). The MOU and payroll
// fields use the labels of the employer form in content/admin.ts.
export const employerSetUpText = {
    heading: 'Set up employer',
    intro: 'Enter the MOU and payroll settings and upload the signed MOU. When you save, the employer is active and the HR and payroll contacts become its portal users.',
    backToApplication: 'Back to the application',
    mouHeading: 'MOU details',
    settingsHeading: 'Payroll settings',
    usersHeading: 'Portal users',
    usersIntro:
        "The applicant already has a login. We email the other contact a link to set their password. If one person is both contacts, enter the applicant's email address and they keep one login.",
    applicantLabel: 'Applicant',
    roles: {
        hr: 'HR contact',
        payroll: 'Payroll contact',
    },
    submitButton: 'Set up employer',
};
