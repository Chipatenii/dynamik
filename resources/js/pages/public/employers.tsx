import { Mail, Phone } from 'lucide-react';
import { ButtonLink } from '@/components/button-link';
import { PageIntro } from '@/components/page-intro';
import { PageSection } from '@/components/page-section';
import { employers, pageNames } from '@/content/site';
import PublicLayout from '@/layouts/public-layout';
import { emailHref, telephoneHref } from '@/lib/links';

// Links are at least 44 px tall so they are easy to tap (CLAUDE.md section 6A, rule 9).
const linkStyle =
    'inline-flex min-h-11 items-center gap-2 text-emerald underline underline-offset-4 hover:text-emerald-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald';

export default function Employers() {
    return (
        <PublicLayout title={pageNames.employers}>
            <PageIntro
                pageName={pageNames.employers}
                heading={employers.heading}
                image="/images/employer-partnerships.webp"
            >
                <p>{employers.text}</p>
            </PageIntro>

            <PageSection tone="surface">
                <ul className="max-w-3xl list-disc space-y-3 rounded-md border border-border bg-white py-6 pr-6 pl-12 text-body text-ink">
                    {employers.benefits.map((benefit) => (
                        <li key={benefit}>{benefit}</li>
                    ))}
                </ul>
            </PageSection>

            <PageSection>
                <p className="text-body text-ink">
                    <span className="font-bold">{employers.partnerLabel}</span>
                </p>
                <p className="mt-2 flex flex-wrap items-center gap-x-3 text-body text-ink">
                    <a href={emailHref(employers.partnerEmail)} className={linkStyle}>
                        <Mail aria-hidden="true" className="size-4 shrink-0" />
                        {employers.partnerEmail}
                    </a>{' '}
                    {employers.partnerOr}{' '}
                    <a href={telephoneHref(employers.partnerPhone)} className={`${linkStyle} tabular-nums`}>
                        <Phone aria-hidden="true" className="size-4 shrink-0" />
                        {employers.partnerPhone}
                    </a>
                </p>
                <div className="mt-6">
                    <ButtonLink href={route('employer.register')}>{employers.button}</ButtonLink>
                </div>
            </PageSection>
        </PublicLayout>
    );
}
