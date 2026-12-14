import { Head, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { PageSection } from '@/components/page-section';
import { type PortalPage, PortalHeader } from '@/components/portal-header';
import { employerNavText } from '@/content/employer';

const navigation: PortalPage[] = [
    { label: employerNavText.home, routeName: 'employer.home' },
    { label: employerNavText.employees, routeName: 'employer.employees.index' },
    { label: employerNavText.deductions, routeName: 'employer.deductions.index' },
];

// An applicant has no employer yet, so only their application (DYN-CR-002).
const applicantNavigation: PortalPage[] = [
    { label: employerNavText.application, routeName: 'employer.application.show' },
];

// The employer portal (PHASES.md P1-X2). Everything shown is limited to the user's own
// employer on the server by the employer scope.
export default function EmployerLayout({ title, children }: { title: string; children: ReactNode }) {
    const { employerUser } = usePage().props;
    const who =
        employerUser === null
            ? null
            : employerUser.employer === null
              ? employerUser.name
              : `${employerUser.name}, ${employerUser.employer}`;

    return (
        <div className="flex min-h-screen flex-col bg-surface">
            <Head title={title} />
            <PortalHeader
                menuId="employer-menu"
                homeRoute="employer.home"
                navLabel={employerNavText.label}
                pages={employerUser?.applicant === true ? applicantNavigation : navigation}
                who={who}
                logoutRoute="employer.logout"
                logoutLabel={employerNavText.logout}
            />
            <main id="main" className="flex-1">
                <PageSection tone="surface">{children}</PageSection>
            </main>
        </div>
    );
}
