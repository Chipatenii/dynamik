import { Head, usePage } from '@inertiajs/react';
import { LayoutDashboard, Users, ClipboardList, FileText, HandCoins } from 'lucide-react';
import { layoutText } from '@/content/ui';
import type { ReactNode } from 'react';
import { IdleWarning } from '@/components/idle-warning';
import { PageSection } from '@/components/page-section';
import { type PortalPage, PortalHeader } from '@/components/portal-header';
import { employerNavText } from '@/content/employer';

const navigation: PortalPage[] = [
    { label: employerNavText.home, routeName: 'employer.home', icon: LayoutDashboard },
    { label: employerNavText.employees, routeName: 'employer.employees.index', icon: Users },
    { label: employerNavText.advances, routeName: 'employer.advances.index', icon: HandCoins },
    { label: employerNavText.deductions, routeName: 'employer.deductions.index', icon: ClipboardList },
];

// An applicant has no employer yet, so only their application (DYN-CR-002).
const applicantNavigation: PortalPage[] = [
    { label: employerNavText.application, routeName: 'employer.application.show', icon: FileText },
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
            <a href="#main" className="sr-only z-20 bg-white px-4 py-3 focus:not-sr-only focus:absolute">
                {layoutText.skipLink}
            </a>
            <PortalHeader
                menuId="employer-menu"
                homeRoute="employer.home"
                navLabel={employerNavText.label}
                pages={employerUser?.applicant === true ? applicantNavigation : navigation}
                who={who}
                logoutRoute="employer.logout"
                logoutLabel={employerNavText.logout}
            />
            <main id="main" tabIndex={-1} className="min-w-0 flex-1 wrap-anywhere focus:outline-none">
                <PageSection tone="surface" compact>
                    {children}
                </PageSection>
            </main>
            <IdleWarning logoutRoute="employer.logout" />
        </div>
    );
}
