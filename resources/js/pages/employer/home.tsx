import { Link, usePage } from '@inertiajs/react';
import { Files, UserCheck, CalendarCheck } from 'lucide-react';
import { WorkQueue, QueueRow } from '@/components/work-queue';
import { ContactLinks } from '@/components/contact-links';
import { type Employee, EmployeeCard } from '@/components/employer/employee-card';
import { OnHoldNotice } from '@/components/employer/payment-section';

import { StatusMessage } from '@/components/form/status-message';
import { employeesText, employerHomeText, employerNavText } from '@/content/employer';
import EmployerLayout from '@/layouts/employer-layout';
import type { AccountStatus } from '@/types/kyc';

type Props = {
    waiting: number;
    requests: { id: number; name: string; amount: string; appliedOn: string }[];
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
    requests,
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

                <WorkQueue
                    heading={employerHomeText.attention}
                    empty={
                        waiting + requestsWaiting + deductionsWaiting === 0
                            ? employerHomeText.clear
                            : employerHomeText.none
                    }
                    items={[
                        {
                            label: employerNavText.advances,
                            icon: Files,
                            count: requestsWaiting,
                            hasPreview: true,
                            action: employerHomeText.seeRequests,
                            href: route('employer.advances.index'),
                            body: (
                                <ul className="divide-y divide-border">
                                    {requests.map((request, index) => (
                                        <QueueRow
                                            key={request.id}
                                            primary={index === 0}
                                            name={request.name}
                                            detail={
                                                <div className="flex flex-wrap gap-x-4">
                                                    <strong className="text-ink">{request.amount}</strong>
                                                    <span>{request.appliedOn}</span>
                                                </div>
                                            }
                                            action={employerHomeText.review}
                                            href={route('employer.advances.show', request.id)}
                                        />
                                    ))}
                                </ul>
                            ),
                        },
                        {
                            label: employerHomeText.waitingButton,
                            icon: UserCheck,
                            count: waiting,
                            hasPreview: true,
                            action: employerHomeText.seeAllWaiting,
                            href: route('employer.employees.index'),
                            body: (
                                <ul className="space-y-4">
                                    {waitingList.map((employee) => (
                                        <li key={employee.id}>
                                            <EmployeeCard employee={employee} headingLevel="h3" />
                                        </li>
                                    ))}
                                </ul>
                            ),
                        },
                        {
                            label: employerHomeText.deductionsHeading,
                            icon: CalendarCheck,
                            count: deductionsWaiting,
                            action: employerHomeText.seeDeductions,
                            href: route('employer.deductions.index'),
                            body: <p className="text-body text-ink">{employerHomeText.deductionHelp}</p>,
                        },
                    ]}
                />
                <div className="grid items-start gap-6 lg:grid-cols-2">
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
        </EmployerLayout>
    );
}
