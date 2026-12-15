import { PricingVersions } from '@/components/admin/pricing-versions';
import type { PricingVersion } from '@/types/pricing';
import { StatusMessage } from '@/components/form/status-message';
import { pricingText } from '@/content/admin';
import AdminLayout from '@/layouts/admin-layout';

// Default pricing, versioned by effective date (PHASES.md P1-X3).
export default function Pricing({ versions, today }: { versions: PricingVersion[]; today: string }) {
    return (
        <AdminLayout title={pricingText.heading}>
            <div className="space-y-6">
                <div className="space-y-2">
                    <h1 className="text-page-title text-ink">{pricingText.heading}</h1>
                    <p className="text-body text-ink-muted">{pricingText.intro}</p>
                </div>
                <StatusMessage />
                <PricingVersions versions={versions} action={route('admin.pricing.store')} today={today} />
            </div>
        </AdminLayout>
    );
}
