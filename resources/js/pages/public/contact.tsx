import { Globe, Mail, MapPin, Phone } from 'lucide-react';
import { PageIntro } from '@/components/page-intro';
import { PageSection } from '@/components/page-section';
import { company, contact, pageNames } from '@/content/site';
import PublicLayout from '@/layouts/public-layout';
import { emailHref, telephoneHref } from '@/lib/links';

// Links are at least 44 px tall so they are easy to tap (CLAUDE.md section 6A, rule 9).
const linkStyle =
    'inline-flex min-h-11 items-center text-emerald underline underline-offset-4 hover:text-emerald-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald';

// Icons sit beside the text they support and are hidden from screen readers (BRAND_UI.md section 5, Icons).
const iconStyle = 'size-4 shrink-0 text-ink-muted';

const rowStyle = 'flex min-h-11 items-center gap-3';

export default function Contact() {
    return (
        <PublicLayout title={pageNames.contact}>
            <PageIntro pageName={pageNames.contact} heading={contact.heading} />

            <PageSection tone="surface">
                <address className="max-w-3xl space-y-2 rounded-md border border-border bg-white p-6 text-body text-ink not-italic">
                    <p className={rowStyle}>
                        <MapPin aria-hidden="true" className={iconStyle} />
                        {company.address}
                    </p>
                    {company.phones.map((phone) => (
                        <p key={phone} className={rowStyle}>
                            <Phone aria-hidden="true" className={iconStyle} />
                            <a href={telephoneHref(phone)} className={`${linkStyle} tabular-nums`}>
                                {phone}
                            </a>
                        </p>
                    ))}
                    <p className={rowStyle}>
                        <Mail aria-hidden="true" className={iconStyle} />
                        <a href={emailHref(company.email)} className={linkStyle}>
                            {company.email}
                        </a>
                    </p>
                    <p className={rowStyle}>
                        <Globe aria-hidden="true" className={iconStyle} />
                        {company.website}
                    </p>
                </address>
            </PageSection>
        </PublicLayout>
    );
}
