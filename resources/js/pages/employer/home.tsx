import { usePage } from '@inertiajs/react';
import { ButtonLink } from '@/components/button-link';
import { StatusMessage } from '@/components/form/status-message';
import { employerHomeText } from '@/content/employer';
import EmployerLayout from '@/layouts/employer-layout';

export default function EmployerHome({ waiting, employees }: { waiting: number; employees: number }) {
    const { employerUser } = usePage().props;

    return (
        <EmployerLayout title={employerHomeText.heading}>
            <div className="space-y-6">
                <h1 className="text-page-title text-ink">{employerUser?.employer ?? employerHomeText.heading}</h1>
                <StatusMessage />
                <div className="grid max-w-3xl gap-6 md:grid-cols-2">
                    <section
                        aria-labelledby="waiting-heading"
                        className="space-y-4 rounded-lg border border-border bg-white p-6"
                    >
                        <h2 id="waiting-heading" className="text-card-heading text-ink">
                            {employerHomeText.waitingHeading}
                        </h2>
                        <p className="text-amount text-ink tabular-nums">{waiting}</p>
                        <ButtonLink href={route('employer.employees.index')}>
                            {employerHomeText.waitingButton}
                        </ButtonLink>
                    </section>
                    <section
                        aria-labelledby="employees-heading"
                        className="space-y-4 rounded-lg border border-border bg-white p-6"
                    >
                        <h2 id="employees-heading" className="text-card-heading text-ink">
                            {employerHomeText.employeesHeading}
                        </h2>
                        <p className="text-amount text-ink tabular-nums">{employees}</p>
                    </section>
                </div>
            </div>
        </EmployerLayout>
    );
}
