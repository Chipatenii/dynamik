import { CalendarDays, ShieldCheck, Users } from 'lucide-react';
import { ButtonLink } from '@/components/button-link';
import { PublicContactLinks } from '@/components/public-contact-links';
import { PageIntro } from '@/components/page-intro';
import { PageSection } from '@/components/page-section';
import { employers, pageNames } from '@/content/site';
import { comparisonText, employerGroups, layoutText } from '@/content/ui';
import PublicLayout from '@/layouts/public-layout';

const groups = [
    { title: employerGroups.people, icon: Users, points: employers.benefits.people },
    { title: comparisonText.payroll, icon: CalendarDays, points: employers.benefits.payroll },
    { title: employerGroups.hr, icon: ShieldCheck, points: employers.benefits.hr },
];

export default function Employers() {
    return (
        <PublicLayout title={pageNames.employers}>
            <PageIntro
                groupPhoto
                tone="sky"
                pageName={pageNames.employers}
                heading={employers.heading}
                image="/images/employer-partnerships.webp"
                actions={
                    <>
                        <ButtonLink href={route('employer.register')}>{employers.button}</ButtonLink>
                        <ButtonLink href={route('employer.login')} variant="text">
                            {layoutText.employerLogin}
                        </ButtonLink>
                    </>
                }
            >
                <p>{employers.text}</p>
            </PageIntro>

            <PageSection spacious>
                <div className="grid gap-8 lg:grid-cols-3 lg:gap-12">
                    {groups.map((group) => (
                        <article key={group.title}>
                            <h2 className="flex items-center gap-3 text-section-heading text-ink">
                                <span className="inline-flex size-11 shrink-0 items-center justify-center rounded-md bg-emerald-tint text-emerald-dark">
                                    <group.icon aria-hidden="true" className="size-5" />
                                </span>
                                {group.title}
                            </h2>
                            <div className="mt-3 space-y-2 text-body text-pretty text-ink-muted">
                                {group.points.map((benefit) => (
                                    <p key={benefit}>{benefit}</p>
                                ))}
                            </div>
                        </article>
                    ))}
                </div>
                <div className="mt-8 grid gap-4 border-t border-border pt-6 md:mt-12 md:grid-cols-2 md:items-center md:gap-8">
                    <h2 className="text-section-heading text-ink">{employers.partnerLabel}</h2>
                    <PublicContactLinks phones={[employers.partnerPhone]} email={employers.partnerEmail} />
                </div>
            </PageSection>
        </PublicLayout>
    );
}
