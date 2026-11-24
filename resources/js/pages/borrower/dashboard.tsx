import { PageSection } from '@/components/page-section';
import { dashboardText } from '@/content/borrower';
import BorrowerLayout from '@/layouts/borrower-layout';

// A first page after login. P1-07 adds account and KYC status, and Phase 2 adds advances.
export default function Dashboard() {
    return (
        <BorrowerLayout title={dashboardText.heading}>
            <PageSection tone="surface">
                <h1 className="text-page-title text-ink">{dashboardText.heading}</h1>
                <p className="mt-6 max-w-2xl rounded-md border border-border bg-white p-6 text-body text-ink">
                    {dashboardText.empty}
                </p>
            </PageSection>
        </BorrowerLayout>
    );
}
