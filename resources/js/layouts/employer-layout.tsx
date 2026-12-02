import { BrandLogo } from '@/components/brand-logo';
import { Head, Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { PageSection } from '@/components/page-section';
import { employerNavText } from '@/content/employer';

const focusRing = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald';

const navigation = [
    { label: employerNavText.home, routeName: 'employer.home' },
    { label: employerNavText.employees, routeName: 'employer.employees.index' },
];

// The employer portal (PHASES.md P1-X2). Everything shown is limited to the user's own
// employer on the server by the employer scope.
export default function EmployerLayout({ title, children }: { title: string; children: ReactNode }) {
    const { employerUser } = usePage().props;

    return (
        <div className="flex min-h-screen flex-col bg-surface">
            <Head title={title} />
            <header className="border-b border-border bg-white">
                <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-2 px-4 py-2 md:px-6">
                    <BrandLogo href={route('employer.home')} />
                    <nav aria-label={employerNavText.label}>
                        <ul className="flex flex-wrap gap-1">
                            {navigation.map((item) => {
                                const current = route().current(item.routeName);

                                return (
                                    <li key={item.routeName}>
                                        <Link
                                            href={route(item.routeName)}
                                            aria-current={current ? 'page' : undefined}
                                            className={`inline-flex min-h-11 items-center rounded-sm px-3 text-body underline-offset-8 hover:text-emerald-dark hover:underline ${focusRing} ${
                                                current ? 'text-emerald underline decoration-2' : 'text-ink'
                                            }`}
                                        >
                                            {item.label}
                                        </Link>
                                    </li>
                                );
                            })}
                        </ul>
                    </nav>
                    <div className="flex items-center gap-3">
                        {employerUser !== null && (
                            <span className="text-caption text-ink-muted">
                                {employerUser.employer === null
                                    ? employerUser.name
                                    : `${employerUser.name}, ${employerUser.employer}`}
                            </span>
                        )}
                        <Link
                            href={route('employer.logout')}
                            method="post"
                            as="button"
                            className={`inline-flex min-h-11 items-center rounded-md border border-border px-4 text-body font-semibold text-ink hover:border-emerald-dark ${focusRing}`}
                        >
                            {employerNavText.logout}
                        </Link>
                    </div>
                </div>
            </header>
            <main id="main" className="flex-1">
                <PageSection tone="surface">{children}</PageSection>
            </main>
        </div>
    );
}
