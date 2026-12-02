import { PricingVersionForm, type PricingVersion, PricingVersionsTable } from '@/components/admin/pricing-versions';
import { StatusMessage } from '@/components/form/status-message';
import { pricingText } from '@/content/admin';
import AdminLayout from '@/layouts/admin-layout';

// Default pricing, versioned by effective date (PHASES.md P1-X3).
export default function Pricing({ versions, today }: { versions: PricingVersion[]; today: string }) {
    return (
        <AdminLayout title={pricingText.heading}>
            <div className="max-w-5xl space-y-6">
                <h1 className="text-page-title text-ink">{pricingText.heading}</h1>
                <p className="text-body text-ink">{pricingText.intro}</p>
                <StatusMessage />
                <section
                    aria-labelledby="versions-heading"
                    className="space-y-4 rounded-lg border border-border bg-white p-6"
                >
                    <h2 id="versions-heading" className="text-section-heading text-ink">
                        {pricingText.versionsHeading}
                    </h2>
                    <PricingVersionsTable versions={versions} />
                </section>
                <section className="rounded-lg border border-border bg-white p-6">
                    <PricingVersionForm action={route('admin.pricing.store')} today={today} />
                </section>
            </div>
        </AdminLayout>
    );
}
