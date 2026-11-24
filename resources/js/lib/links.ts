// Borrower registration is built in P1-05. Until then this address shows the 404 page.
export const registerUrl = '/app/register';

export const appName = import.meta.env.VITE_APP_NAME;

export function telephoneHref(phone: string): string {
    return `tel:${phone.replaceAll(' ', '')}`;
}

export function emailHref(email: string): string {
    return `mailto:${email}`;
}
