import { Mail, Phone } from 'lucide-react';
import { company } from '@/content/site';
import { emailHref, telephoneHref } from '@/lib/links';

const focusRing = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald';

// Dynamik's phone numbers and email from CONTENT.md section 10, as links to call or write.
export function ContactLinks() {
    return (
        <ul className="space-y-1">
            {company.phones.map((phone) => (
                <li key={phone}>
                    <a
                        href={telephoneHref(phone)}
                        className={`inline-flex min-h-11 items-center gap-3 text-body text-emerald tabular-nums underline underline-offset-4 hover:text-emerald-dark ${focusRing}`}
                    >
                        <Phone aria-hidden="true" className="size-4 shrink-0" />
                        {phone}
                    </a>
                </li>
            ))}
            <li>
                <a
                    href={emailHref(company.email)}
                    className={`inline-flex min-h-11 items-center gap-3 text-body break-all text-emerald underline underline-offset-4 hover:text-emerald-dark ${focusRing}`}
                >
                    <Mail aria-hidden="true" className="size-4 shrink-0" />
                    {company.email}
                </a>
            </li>
        </ul>
    );
}
