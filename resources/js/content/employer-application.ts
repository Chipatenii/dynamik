// Wording for employer self-registration (DYN-CR-002, PHASES.md P1-D1 to P1-D3). Not in
// CONTENT.md. Approved by Innocent on 14 December 2026. tests/Unit/EmployerApplicationCopyTest.php
// lists every string here.

export const applicantRegisterText = {
    heading: 'Apply to become a partner employer',
    intro: 'Start with your own details. You must be the HR contact or the payroll contact for your company. We will send you a code to confirm your sign-up.',
    nameLabel: 'Your full name',
    emailLabel: 'Your work email address',
    emailHelper: 'You will use this email address to log in.',
    phoneLabel: 'Your mobile number',
    phoneHelper: 'A Zambian number that starts with 07 or 09.',
    roleLabel: 'Your role',
    roleChoose: 'Choose your role',
    roles: {
        hr: 'HR contact',
        payroll: 'Payroll or finance contact',
    },
    button: 'Continue',
    haveAccount: 'Already applied?',
    loginLink: 'Log in to the employer portal',
};

// The code page of the sign-up. Approved by Innocent on 30 December 2026.
export const applicantCodeText = {
    heading: 'Confirm your sign-up',
    bothSent: 'We sent one code to your email address and another to your mobile number. You can use either one.',
    button: 'Confirm code',
};

export const applicantSentText = {
    heading: 'Check your email',
    text: 'Your sign-up is confirmed. We sent a link to your email address. Use it to choose your password, then log in to complete your application.',
    noEmail: 'If the email does not arrive within a few minutes, check your spam folder or ask for a new link.',
    newLinkButton: 'Ask for a new link',
};

export const applicationText = {
    heading: 'Your partner employer application',
    intro: 'Answer the questions and upload the documents. Your answers are kept when you save them, so you can come back later. When everything is complete, send the application to Dynamik.',
    status: {
        draft: 'Not sent yet',
        submitted: 'With Dynamik',
        changes_requested: 'Changes requested',
        approved: 'Approved',
        rejected: 'Not approved',
    },
    statusMessage: {
        draft: 'Complete the form and upload the documents, then send your application.',
        submitted: 'Dynamik is reviewing your application. We will email you once it has been reviewed.',
        changes_requested:
            'Dynamik asked for some changes. Update your answers or documents, then send the application again.',
        approved: 'Your application was approved. Dynamik will contact you about the partnership agreement.',
        rejected: 'Your application was not approved.',
    },
    reasonLabel: 'Note from Dynamik',
    missingHeading: 'Still needed before you can send it',
    staffSplit: 'Permanent, fixed-term and casual staff must add up to the total number of employees.',
    readyText: 'Everything is complete. You can send your application.',
    companyHeading: 'Company details',
    contactsHeading: 'Contacts',
    hrHeading: 'HR contact',
    payrollHeading: 'Payroll or finance contact',
    yourContact: 'These are your details. Your mobile number and email address are the ones you signed up with.',
    workforceHeading: 'Workforce and payroll',
    frequencyLabel: 'Payroll frequency',
    monthly: 'Monthly',
    frequencyHelper: 'Dynamik works only with monthly payroll.',
    preferencesHeading: 'Preferences',
    preferencesIntro:
        'Tell us what you would prefer. These answers are optional. Dynamik sets the final terms when it approves your application.',
    chooseOption: 'Choose an option',
    amountHelper: 'In kwacha, such as 250000.',
    payDayHelper: 'The day of the month your staff are paid, from 1 to 31.',
    optional: 'Optional',
    saveButton: 'Save answers',
    answersHeading: 'Your answers',
    fields: {
        legal_name: 'Registered company name',
        trading_name: 'Trading name (optional)',
        pacra_number: 'PACRA registration number',
        tpin: 'Taxpayer identification number (TPIN)',
        business_line: 'Main line of business',
        physical_address: 'Physical address',
        official_email: 'Official company email address',
        website: 'Website (optional)',
        hr_name: 'HR contact full name',
        hr_job_title: 'HR contact job title',
        hr_phone: 'HR contact mobile number',
        hr_email: 'HR contact email address',
        payroll_name: 'Payroll contact full name',
        payroll_job_title: 'Payroll contact job title',
        payroll_phone: 'Payroll contact mobile number',
        payroll_email: 'Payroll contact email address',
        total_employees: 'Total number of employees',
        permanent_employees: 'Permanent employees',
        fixed_term_employees: 'Fixed-term employees',
        casual_employees: 'Casual or part-time employees',
        average_gross_payroll: 'Average monthly gross payroll in ZMW',
        pay_day: 'Pay date',
        programme: 'Advance programme',
        preferred_limit: 'Preferred advance limit per employee in ZMW',
        minimum_service_months: 'Minimum months of service before staff can apply',
        repayment_method: 'Repayment method',
    },
    contactFields: {
        name: 'Full name',
        jobTitle: 'Job title',
        phone: 'Mobile number',
        email: 'Email address',
    },
    programmes: {
        one_month: 'Repaid in 1 month',
        several_months: 'Repaid over several months',
    },
    repaymentMethods: {
        payroll_deduction: 'Payroll deduction',
        direct_settlement: 'Direct payment by the employee',
    },
    documentsHeading: 'Company documents',
    documentsIntro: 'Upload clear copies. PDF, JPEG or PNG files only.',
    documentTypes: {
        certificate_of_incorporation: {
            heading: 'Certificate of incorporation',
            helper: 'A copy of your certificate of incorporation.',
            button: 'Upload certificate',
        },
        tax_certificate: {
            heading: 'Tax clearance or TPIN certificate',
            helper: 'A copy of your tax clearance certificate or your TPIN certificate.',
            button: 'Upload tax certificate',
        },
        bank_statement: {
            heading: 'Bank statements',
            helper: "Your company's bank statements for the last 3 months, in 1 to 3 files.",
            button: 'Upload bank statement',
        },
        sample_payroll: {
            heading: 'Sample payroll',
            helper: 'A sample of your payroll with the employee names removed.',
            button: 'Upload sample payroll',
        },
        company_profile: {
            heading: 'Company profile or board resolution',
            helper: 'Optional. Up to 2 files.',
            button: 'Upload company profile',
        },
    },
    submitHeading: 'Send your application',
    submitText: 'Check your answers first. You cannot change them while Dynamik reviews your application.',
    submitButton: 'Send application',
};
