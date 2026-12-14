// Wording for the borrower documents screen (PHASES.md P1-06) and the documents panel on
// the dashboard (P1-07). Not in CONTENT.md. Approved by Innocent on 14 December 2026.
// tests/Unit/KycCopyTest.php lists every string here.

export const documentsText = {
    heading: 'Your documents',
    intro: 'Upload clear copies of these documents so we can confirm who you are. This is our Know Your Customer (KYC) check.',
    finishLater: 'You can leave this page and finish later. Your files are saved.',
    complete: 'Complete',
    needed: 'Still needed',
    fileLabel: 'Choose a file',
    fileHelperStart: 'PDF, JPEG or PNG, up to',
    fileHelperEnd: 'MB.',
    fileNumber: 'File',
    uploadedOn: 'Uploaded on',
    reasonLabel: 'Reason',
    download: 'Download file',
    remove: 'Remove file',
    types: {
        nrc: {
            heading: 'National Registration Card (NRC)',
            helper: 'A copy of your NRC as one file, or the front and back as two files.',
            button: 'Upload NRC',
        },
        payslip: {
            heading: 'Payslips',
            helper: 'Your payslips for the last 3 months, one file for each month.',
            button: 'Upload payslip',
        },
        bank_statement: {
            heading: 'Bank statements',
            helper: 'Your bank statements for the last 3 months, in 1 to 3 files.',
            button: 'Upload bank statement',
        },
        proof_of_residence: {
            heading: 'Proof of residence',
            helper: 'One document that shows where you live.',
            button: 'Upload proof of residence',
        },
    },
    review: {
        pending: 'Waiting for review',
        accepted: 'Accepted',
        rejected: 'Not accepted',
    },
};

// The borrower's KYC status, on the documents screen and the dashboard.
export const kycStatusText = {
    label: {
        not_submitted: 'Not submitted',
        submitted: 'Under review',
        approved: 'Approved',
        rejected: 'Not accepted',
    },
    message: {
        not_submitted: 'Upload every document below. We review them once they are all here.',
        submitted: 'We have all your documents and are reviewing them.',
        approved: 'Your documents are approved.',
        rejected: 'Some of your files were not accepted. Replace the files marked Not accepted.',
    },
};

export const kycPanelText = {
    heading: 'Your documents',
    message: {
        not_submitted: 'Upload your documents so we can confirm who you are.',
        submitted: 'We are reviewing your documents.',
        approved: 'Your documents are approved.',
        rejected: 'Some of your files were not accepted. Replace them so we can finish our check.',
    },
    button: {
        not_submitted: 'Upload your documents',
        submitted: 'View your documents',
        approved: 'View your documents',
        rejected: 'Replace files',
    },
};
