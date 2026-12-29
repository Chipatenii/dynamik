// Every string in this file is copied word for word from CONTENT.md.
// tests/Unit/SiteContentTest.php fails if a string here is not in CONTENT.md, or if
// text from CONTENT.md sections 1 to 10 is missing from here. Edit CONTENT.md first.

export const company = {
    registeredName: 'Dynamik Credit Solutions Limited',
    // What the company is, under the new Bank of Zambia Act (client, 19 December 2026).
    description: 'Dynamik Credit Solutions Limited is a Digital Financial Services Provider.',
    registration: 'PACRA registration number 120261054996',
    address: 'Plot 14956, Sesheke Road, Minsundu, Ndola, Zambia',
    phones: ['+260 962 663 638', '+260 977 183 840'],
    phonesInText: '+260 962 663 638 and +260 977 183 840',
    email: 'info@dynamik.co.zm',
    website: 'dynamik.co.zm',
};

export const pageNames = {
    home: 'Home',
    about: 'About us',
    lendingApproach: 'Our lending approach',
    salaryAdvances: 'Salary advances',
    collateralLoans: 'Collateral-backed loans',
    howToApply: 'How to apply',
    employers: 'Employers',
    responsibleLending: 'Responsible lending',
    contact: 'Contact',
    terms: 'Terms and conditions',
    privacy: 'Privacy notice',
};

export const home = {
    heading: 'Finance that moves life forward',
    text: 'When timing matters, access to credit can help people and businesses take their next step.',
    primaryButton: 'Apply for a salary advance',
    secondaryButton: 'See our loans',
    introduction: [
        'Dynamik Credit Solutions Limited provides short to medium-term credit for salaried employees, individuals and micro, small and medium enterprises.',
        'Based in Ndola, our approach combines clear terms, responsive service and responsible lending. We help clients bridge cash flow gaps with products suited to how they earn and repay.',
    ],
};

export const lendingApproach = {
    heading: 'Credit shaped around how you earn',
    text: 'Two families of credit products, tailored to different sources of income and repayment arrangements.',
    salaryAdvances: {
        title: 'Salary advances',
        text: 'For employees of organisations with a Memorandum of Understanding (MOU) with Dynamik. Choose payroll deduction or direct settlement, as agreed with the employer.',
    },
    collateralLoans: {
        title: 'Collateral-backed loans',
        text: 'For non-salaried individuals and businesses. Access credit secured against an eligible asset, for personal needs or business activity.',
    },
};

export const about = {
    companyHeading: 'Our company',
    company: [
        'Dynamik Credit Solutions Limited is a Digital Financial Services Provider, incorporated in Zambia in September 2026 as a private limited liability company. We provide dependable access to credit on clear, fair terms.',
        'Our lending rests on two pillars: salary advances for employees of partner organisations, and collateral-backed loans for individuals and businesses.',
        "Every product is designed around speed, transparency and responsible lending, with assessment that considers each client's ability to repay.",
    ],
    principlesHeading: 'The principles behind every advance',
    vision: {
        label: 'Our vision',
        text: 'To become a trusted regional leader in financial inclusion and economic empowerment.',
    },
    mission: {
        label: 'Our mission',
        text: 'To bridge cash flow gaps for salaried employees, individuals and MSMEs through transparent and ethical lending.',
    },
    valueColumn: 'Value',
    descriptionColumn: 'Description',
    values: [
        { value: 'Integrity', description: 'We do what we say, and we lend responsibly.' },
        { value: 'Transparency', description: 'Clear terms and charges, explained before you sign.' },
        { value: 'Speed', description: 'Quick decisions and fast disbursement.' },
        { value: 'Customer-centricity', description: "Products built around our clients' real needs." },
        { value: 'Accountability', description: 'We own our decisions and treat every client with respect.' },
    ],
    leadershipHeading: 'Experience behind every decision',
    leaders: [
        {
            name: 'Ian Chitalu',
            role: 'Chief Executive and Financial Officer',
            description: 'A seasoned finance professional with over 20 years of industry experience.',
        },
        {
            name: 'Mervis Mwansa',
            role: 'Chief Operations Officer',
            description: 'Over 5 years of experience in administrative management.',
        },
    ],
    team: 'Our leadership team is supported by dedicated loan officers, risk analysts and customer support staff.',
};

export const salaryAdvances = {
    heading: 'Support between paydays',
    text: 'Salary advances for employees of organisations that have an MOU with Dynamik.',
    facts: [
        { label: 'Amount', value: 'Up to 40% of net pay' },
        { label: 'Turnaround', value: 'Within 24 hours' },
    ],
    howYouRepayLabel: 'How you repay',
    tenureLabel: 'Tenure',
    options: [
        {
            title: 'Payroll-deducted advance',
            howYouRepay: "Deducted directly through the employer's payroll",
            tenure: '1 to 12 months',
            requirementsHeading: 'What you need for a payroll-deducted advance',
            requirements: [
                'Latest payslip',
                'NRC copy',
                'Employer confirmation letter',
                'Signed payroll deduction mandate',
            ],
        },
        {
            title: 'Direct settlement advance',
            howYouRepay: 'Direct Debit and Credit Clearing (DDACC), standing order, mobile money or bank transfer',
            tenure: '1 month',
            requirementsHeading: 'What you need for a direct settlement advance',
            requirements: ['Latest payslip', 'NRC copy', 'Employer recommendation or verification'],
        },
    ],
    button: 'Apply for a salary advance',
};

export const collateralLoans = {
    heading: 'Put your assets to work',
    facts: [
        { label: 'Amount', value: 'Up to 50% of the assessed value of the security' },
        {
            label: 'Turnaround',
            value: '2 to 5 business days. Evaluation and disbursement, subject to verification and approval.',
        },
    ],
    purposeLabel: 'Purpose',
    securityLabel: 'Accepted security',
    tenureLabel: 'Tenure',
    options: [
        {
            title: 'Individual collateral loan',
            purpose: 'Personal development, asset acquisition or emergency capital',
            security: 'Insured motor vehicles, landed property or title deeds, and household goods',
            tenure: '1 to 3 months',
            requirementsHeading: 'What you need for an individual collateral loan',
            requirements: ['NRC copy', 'Proof of ownership of the security'],
        },
        {
            title: 'SME and business collateral loan',
            purpose: 'Working capital, invoice discounting, order financing and equipment purchase',
            security: 'Titled property, movable business assets or hypothecation',
            tenure: '1 to 12 months',
            requirementsHeading: 'What you need for an SME or business collateral loan',
            requirements: [
                'PACRA registration',
                'ZRA tax clearance certificate',
                "6 months' bank statements",
                'Business financial projections',
            ],
        },
    ],
    securedCreditLabel: 'For secured credit',
    securedCredit: 'Contact our team to discuss the asset and documents required for your application.',
    button: 'Contact our team',
};

export const howToApply = {
    heading: 'Applying for a salary advance',
    steps: [
        {
            title: 'Register once.',
            text: 'Register online with your NRC and Know Your Customer (KYC) documents.',
        },
        {
            title: 'Employer confirmation.',
            text: 'Your employer confirms you are an employee, then Dynamik confirms your account.',
        },
        {
            title: 'Apply.',
            text: 'Choose the amount and repayment period, and upload the documents we ask for.',
        },
        {
            title: 'Approval and offer.',
            text: 'Your employer approves the advance and you receive an offer showing every charge. Accept it with the code sent to your phone.',
        },
        {
            title: 'Get paid.',
            text: 'Receive your money by mobile money, and repay on payday through payroll deduction or direct settlement.',
        },
    ],
    button: 'Create your account',
};

export const employers = {
    heading: 'A practical benefit for your people',
    text: 'We partner with employers through an MOU to give staff access to salary advances with clear terms and agreed repayment arrangements.',
    benefits: {
        people: [
            'A benefit that supports employees between paydays.',
            'Advances capped at a share of net pay after existing loan commitments.',
        ],
        payroll: [
            'Payroll deduction or direct settlement by the employee.',
            'Clear monthly schedules of advances due for easier processing.',
        ],
        hr: ['Employee information handled with care and discretion.'],
    },
    // Read in this order: "To partner with us: info@dynamik.co.zm or +260 962 663 638".
    partnerLabel: 'To partner with us',
    partnerEmail: 'info@dynamik.co.zm',
    partnerOr: 'or',
    partnerPhone: '+260 962 663 638',
    button: 'Become a partner employer',
};

export const responsibleLending = {
    heading: 'Confidence begins with responsible lending',
    commitments: [
        {
            title: 'Credit assessment',
            text: 'Every application is assessed using debt-to-income ratio, cash flow verification and credit history, so clients borrow within their ability to repay.',
        },
        {
            title: 'Identity checks',
            text: "We verify each client's national identity and follow Know Your Customer (KYC) and Anti-Money Laundering (AML) requirements.",
        },
        {
            title: 'Data protection',
            text: "Client information is collected and handled in line with Zambia's Data Protection Act, 2021.",
        },
        {
            title: 'Fair collections',
            text: 'Our recovery process is fair and transparent, respecting borrower dignity while protecting the health of our portfolio.',
        },
    ],
};

export const contact = {
    heading: "Let's take the next step",
};

// CONTENT.md section 10: legal text comes from Dynamik. Never write it here.
export const legalPlaceholder = 'Content to be supplied by Dynamik';

// CONTENT.md section 11, charges summary labels.
export const chargeLabels = {
    amount: 'Amount you applied for',
    applicationFee: 'Application fee',
    youReceive: 'You receive',
    charges: 'Service fee and interest',
    monthlyRepayment: 'Monthly repayment',
    totalRepayment: 'Total repayment',
    firstRepaymentDate: 'First repayment date',
    // Direct settlement is repaid once (PHASES.md P1-R1, the client's request of 16 December 2026).
    // Approved by Innocent on 18 December 2026.
    repaymentDate: 'Repayment date',
};
