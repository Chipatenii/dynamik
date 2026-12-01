import { usePage } from '@inertiajs/react';
import { ButtonLink } from '@/components/button-link';
import { StatusMessage } from '@/components/form/status-message';
import { adminHomeText } from '@/content/admin';
import AdminLayout from '@/layouts/admin-layout';

export default function AdminHome({ kycWaiting }: { kycWaiting: number | null }) {
    const { staff } = usePage().props;

    return (
        <AdminLayout title={adminHomeText.heading}>
            <div className="space-y-6">
                <h1 className="text-page-title text-ink">{adminHomeText.heading}</h1>
                <StatusMessage />
                {staff !== null && (
                    <p className="text-body wrap-anywhere text-ink">{`${adminHomeText.welcome} ${staff.name}`}</p>
                )}
                {kycWaiting === null ? (
                    <p className="max-w-2xl rounded-lg border border-border bg-white p-6 text-body text-ink">
                        {adminHomeText.noAccess}
                    </p>
                ) : (
                    <section
                        aria-labelledby="kyc-heading"
                        className="max-w-2xl space-y-4 rounded-lg border border-border bg-white p-6"
                    >
                        <h2 id="kyc-heading" className="text-card-heading text-ink">
                            {adminHomeText.kycHeading}
                        </h2>
                        <p className="text-amount text-ink tabular-nums">{kycWaiting}</p>
                        <ButtonLink href={route('admin.kyc.index')}>{adminHomeText.kycButton}</ButtonLink>
                    </section>
                )}
            </div>
        </AdminLayout>
    );
}
