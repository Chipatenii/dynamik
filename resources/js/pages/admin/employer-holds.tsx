import { usePage } from '@inertiajs/react';
import { ReasonForm } from '@/components/admin/reason-form';
import { FigureList } from '@/components/figure-list';
import { StatusMessage } from '@/components/form/status-message';
import { ListMessage, PageHeading } from '@/components/page-heading';
import { Pager } from '@/components/pager';
import { adminConfirmText, employerHoldsText, kycReviewText } from '@/content/admin';
import AdminLayout from '@/layouts/admin-layout';
import type { Paginated } from '@/types/pagination';

type Row = { id: number; name: string; reason: string | null; owed: string };

// Employers whose staff cannot apply because a payment is late (PHASES.md P2-E5). The CEO or
// the COO lifts a hold with a reason.
export default function EmployerHolds({ employers, canLift }: { employers: Paginated<Row>; canLift: boolean }) {
    const { errors } = usePage().props as { errors: Record<string, string | undefined> };

    return (
        <AdminLayout title={employerHoldsText.heading}>
            <div className="space-y-6">
                <PageHeading title={employerHoldsText.heading} intro={employerHoldsText.intro} />
                <StatusMessage />
                {errors.hold !== undefined && (
                    <p role="alert" className="rounded-md border border-danger bg-white p-4 text-body text-danger">
                        {errors.hold}
                    </p>
                )}
                {employers.data.length === 0 ? (
                    <ListMessage>{employerHoldsText.empty}</ListMessage>
                ) : (
                    <ul className="space-y-4">
                        {employers.data.map((row) => (
                            <li key={row.id} className="space-y-4 rounded-lg border border-border bg-white p-4 md:p-6">
                                <div>
                                    <h2 className="text-card-heading wrap-anywhere text-ink">{row.name}</h2>
                                    <p className="text-body text-ink">{row.reason}</p>
                                </div>
                                <FigureList rows={[[employerHoldsText.owedLabel, row.owed]]} />
                                {canLift && (
                                    <ReasonForm
                                        label={employerHoldsText.lift}
                                        fieldLabel={employerHoldsText.liftReasonLabel}
                                        cancelLabel={employerHoldsText.cancel}
                                        action={route('admin.employer-holds.lift', row.id)}
                                        confirmation={{ action: adminConfirmText.liftHold, name: row.name }}
                                    />
                                )}
                            </li>
                        ))}
                    </ul>
                )}
                <Pager
                    previous={employers.prev_page_url}
                    next={employers.next_page_url}
                    previousLabel={kycReviewText.previous}
                    nextLabel={kycReviewText.next}
                />
            </div>
        </AdminLayout>
    );
}
