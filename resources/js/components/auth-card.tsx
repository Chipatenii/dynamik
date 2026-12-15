import type { ReactNode } from 'react';
import { PageSection } from '@/components/page-section';

// A sign-up or login form on the app's surface background (BRAND_UI.md section 2).
export function AuthCard({ heading, children }: { heading: string; children: ReactNode }) {
    return (
        <PageSection tone="surface" compact>
            <div className="mx-auto max-w-md">
                <h1 className="text-page-title text-ink">{heading}</h1>
                <div className="mt-6 space-y-6 rounded-lg border border-border bg-white p-4 sm:p-6 md:p-8">
                    {children}
                </div>
            </div>
        </PageSection>
    );
}
