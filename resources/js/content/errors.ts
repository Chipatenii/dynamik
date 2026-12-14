// Wording for the error pages (SECURITY.md item 12). Not in CONTENT.md. Approved by
// Innocent on 14 December 2026. tests/Unit/ErrorCopyTest.php lists every string here.

export const errorText = {
    reference: 'Reference',
    homeButton: 'Go to the home page',
    tooManyStart: 'Try again in',
    tooManyEndOne: 'minute.',
    tooManyEnd: 'minutes.',
    pages: {
        403: {
            heading: 'You cannot open this page',
            text: 'Your account does not have access to this page.',
        },
        404: {
            heading: 'We cannot find this page',
            text: 'Check the address, or start again from the home page.',
        },
        419: {
            heading: 'This page has expired',
            text: 'Go back, refresh the page and try again.',
        },
        429: {
            heading: 'Too many attempts',
            text: 'Wait a few minutes, then try again.',
        },
        500: {
            heading: 'Something went wrong',
            text: 'We could not finish this request. Try again in a few minutes.',
        },
        503: {
            heading: 'Dynamik is briefly unavailable',
            text: 'Try again in a few minutes.',
        },
    },
};
