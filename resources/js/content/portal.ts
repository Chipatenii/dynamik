// Wording for the login, 2FA and password screens shared by the staff portal and the
// employer portal (PHASES.md P1-08 and P1-X2). Not in CONTENT.md. Approved by
// Innocent on 14 December 2026. tests/Unit/PortalCopyTest.php lists every string here.

export type Portal = 'staff' | 'employer';

// The route name prefix for each portal.
export const portalPrefix: Record<Portal, string> = {
    staff: 'admin',
    employer: 'employer',
};

export const portalText: Record<
    Portal,
    {
        loginHeading: string;
        setupIntro: string;
        continueButton: string;
        requestIntro: string;
        backToLogin: string;
        qrAlt: string;
    }
> = {
    staff: {
        loginHeading: 'Staff login',
        setupIntro:
            'Staff accounts need a second step at every login. Scan this QR code with an authenticator app on your phone.',
        continueButton: 'Continue to the staff portal',
        requestIntro: 'Enter your staff email address and we will send you a link.',
        backToLogin: 'Back to staff login',
        qrAlt: 'QR code to add your Dynamik staff account to an authenticator app',
    },
    employer: {
        loginHeading: 'Employer login',
        setupIntro:
            'Employer accounts need a second step at every login. Scan this QR code with an authenticator app on your phone.',
        continueButton: 'Continue to the employer portal',
        requestIntro: 'Enter your work email address and we will send you a link.',
        backToLogin: 'Back to employer login',
        qrAlt: 'QR code to add your Dynamik employer account to an authenticator app',
    },
};

export const loginText = {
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
    // Says what happens, not only Continue (BRAND_UI.md section 4, Buttons).
    challengeButton: 'Log in',
    setupHeading: 'Set up your authenticator app',
    secretLabel: 'If you cannot scan the code, enter this key in the app instead',
    setupButton: 'Turn on two-step login',
    recoveryHeading: 'Save your recovery codes',
    recoveryCodesIntro:
        'Keep these codes somewhere safe. If you lose your phone, each code lets you log in once. You will not see them again.',
};

export const passwordText = {
    requestHeading: 'Reset your password',
    requestButton: 'Send link',
    resetHeading: 'Choose your password',
    passwordLabel: 'New password',
    passwordHelperStart: 'At least',
    passwordHelperEnd: 'characters, with letters and numbers',
    confirmLabel: 'Confirm new password',
    resetButton: 'Save password',
};
