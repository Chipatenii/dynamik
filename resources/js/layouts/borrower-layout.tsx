import { Head, Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { dashboardText } from '@/content/borrower';

// The logged-in borrower portal. The logo joins the header once the SVG master arrives
// (BRAND_UI.md section 1).
export default function BorrowerLayout({ title, children }: { title: string; children: ReactNode }) {
    return (
        <div className="flex min-h-screen flex-col bg-surface">
            <Head title={title} />
            <header className="border-b border-border bg-white">
                <div className="mx-auto flex min-h-16 max-w-6xl items-center justify-end px-4 md:px-6">
                    <Link
                        href={route('borrower.logout')}
                        method="post"
                        as="button"
                        className="inline-flex min-h-11 items-center rounded-md border border-border px-4 text-body font-semibold text-ink hover:border-emerald-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald"
                    >
                        {dashboardText.logout}
                    </Link>
                </div>
            </header>
            <main id="main" className="flex-1">
                {children}
            </main>
        </div>
    );
}
