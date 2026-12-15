import { PricingVersions } from '@/components/admin/pricing-versions';
import { PageHeading } from '@/components/page-heading';
import type { PricingVersion } from '@/types/pricing';
import { StatusMessage } from '@/components/form/status-message';
import { pricingText } from '@/content/admin';
import AdminLayout from '@/layouts/admin-layout';

// Default pricing, versioned by effective date (PHASES.md P1-X3).
export default function Pricing({ versions, today }: { versions: PricingVersion[]; today: string }) {
    return (
        <AdminLayout title={pricingText.heading}>
            <div className="space-y-6">
                <PageHeading title={pricingText.heading} intro={pricingText.intro} />
                <StatusMessage />
                <PricingVersions versions={versions} action={route('admin.pricing.store')} today={today} />
            </div>
        </AdminLayout>
    );
}
