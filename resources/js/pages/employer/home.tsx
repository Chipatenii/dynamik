import { Link, usePage } from '@inertiajs/react';
import { ContactLinks } from '@/components/contact-links';
import { type Employee, EmployeeCard } from '@/components/employer/employee-card';
import { OnHoldNotice } from '@/components/employer/payment-section';
import { ButtonLink } from '@/components/button-link';
import { StatusMessage } from '@/components/form/status-message';
import { employeesText, employerHomeText } from '@/content/employer';
import EmployerLayout from '@/layouts/employer-layout';
import type { AccountStatus } from '@/types/kyc';

type Props = {
    waiting: number;
    requestsWaiting: number;
    deductionsWaiting: number;
    onHold: boolean;
    employees: number;
    statusCounts: Record<AccountStatus, number>;
    // The oldest few waiting employees, to confirm here without opening the list.
    waitingList: Employee[];
};

const statusOrder: AccountStatus[] = ['pending_employer', 'pending_lender', 'active', 'rejected', 'suspended', 'left'];

const panel = 'rounded-lg border border-border bg-white p-4 md:p-6';

// The employer portal home (PHASES.md P1-X2 and P1-C1): who is waiting for the employer to
// confirm them, their staff by account status, and how to reach Dynamik.
export default function EmployerHome({
    waiting,
    requestsWaiting,
    deductionsWaiting,
    onHold,
    employees,
    statusCounts,
    waitingList,
}: Props) {
    const { employerUser, errors } = usePage().props;

    return (
        <EmployerLayout title={employerHomeText.heading}>
            <div className="space-y-6">
                <h1 className="text-page-title text-ink">{employerUser?.employer ?? employerHomeText.heading}</h1>
                <StatusMessage />
                {onHold && <OnHoldNotice />}
                {errors.employee !== undefined && (
                    <p role="alert" className="rounded-md border border-danger bg-white p-4 text-body text-danger">
                        {errors.employee}
                    </p>
                )}

                {requestsWaiting > 0 && (
                    <section aria-labelledby="requests-heading" className={`${panel} space-y-4`}>
                        <div className="flex flex-wrap items-baseline justify-between gap-3">
                            <h2 id="requests-heading" className="text-section-heading text-ink">
                                {employerHomeText.requestsHeading}
                            </h2>
                            <p className="text-amount text-ink tabular-nums">{requestsWaiting}</p>
                        </div>
                        <ButtonLink href={route('employer.advances.index')}>{employerHomeText.seeRequests}</ButtonLink>
                    </section>
                )}

                {deductionsWaiting > 0 && (
                    <section aria-labelledby="deductions-heading" className={`${panel} space-y-4`}>
                        <div className="flex flex-wrap items-baseline justify-between gap-3">
                            <h2 id="deductions-heading" className="text-section-heading text-ink">
                                {employerHomeText.deductionsHeading}
                            </h2>
                            <p className="text-amount text-ink tabular-nums">{deductionsWaiting}</p>
                        </div>
                        <ButtonLink href={route('employer.deductions.index')}>
                            {employerHomeText.seeDeductions}
                        </ButtonLink>
                    </section>
                )}

                <div className="grid items-start gap-6 lg:grid-cols-3">
                    <section aria-labelledby="waiting-heading" className="space-y-4 lg:col-span-2">
                        <div className="flex flex-wrap items-baseline justify-between gap-3">
                            <h2 id="waiting-heading" className="text-section-heading text-ink">
                                {employerHomeText.waitingHeading}
                            </h2>
                            <p className="text-amount text-ink tabular-nums">{waiting}</p>
                        </div>
                        {waitingList.length === 0 ? (
                            <p className={`${panel} text-body text-ink`}>{employeesText.empty}</p>
                        ) : (
                            <ul className="space-y-4">
                                {waitingList.map((employee) => (
                                    <li key={employee.id}>
                                        <EmployeeCard employee={employee} headingLevel="h3" />
                                    </li>
                                ))}
                            </ul>
                        )}
                        {waiting > waitingList.length && (
                            <ButtonLink href={route('employer.employees.index')} variant="secondary">
                                {employerHomeText.seeAllWaiting}
                            </ButtonLink>
                        )}
                    </section>

                    <div className="space-y-6">
                        <section aria-labelledby="staff-heading" className={`${panel} space-y-4`}>
                            <h2 id="staff-heading" className="text-card-heading text-ink">
                                {employerHomeText.employeesHeading}
                            </h2>
                            <dl className="divide-y divide-border">
                                {statusOrder.map((status) => (
                                    <div key={status} className="flex items-baseline justify-between gap-4 py-2">
                                        <dt className="text-body text-ink">{employeesText.status[status]}</dt>
                                        <dd className="text-body text-ink tabular-nums">{statusCounts[status]}</dd>
                                    </div>
                                ))}
                                <div className="flex items-baseline justify-between gap-4 pt-3">
                                    <dt className="text-body font-bold text-ink">{employerHomeText.total}</dt>
                                    <dd className="text-body font-bold text-ink tabular-nums">{employees}</dd>
                                </div>
                            </dl>
                            {/* A plain link, as its label names a list rather than an action. */}
                            <Link
                                href={route('employer.employees.index', { show: 'all' })}
                                className="inline-flex min-h-11 items-center text-body text-emerald underline underline-offset-4 hover:text-emerald-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald"
                            >
                                {employeesText.showAll}
                            </Link>
                        </section>

                        <section aria-labelledby="contact-heading" className={`${panel} space-y-3`}>
                            <h2 id="contact-heading" className="text-card-heading text-ink">
                                {employerHomeText.contactHeading}
                            </h2>
                            <p className="text-body text-ink">{employerHomeText.contactText}</p>
                            <ContactLinks />
                        </section>
                    </div>
                </div>
            </div>
        </EmployerLayout>
    );
}
