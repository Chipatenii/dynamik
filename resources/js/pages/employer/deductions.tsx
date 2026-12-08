import { DeductionTable } from '@/components/deduction-table';
import { deductionsText } from '@/content/employer';
import EmployerLayout from '@/layouts/employer-layout';

type Line = {
    id: number;
    name: string;
    employeeNumber: string | null;
    instalment: number;
    of: number | null;
    amount: string | null;
};

type Props = {
    schedules: { id: number; payday: string; total: string | null; lines: Line[] }[];
    upcoming: (Line & { dueDate: string })[];
};

const headings = {
    name: deductionsText.nameColumn,
    number: deductionsText.numberColumn,
    instalment: deductionsText.instalmentColumn,
    amount: deductionsText.amountColumn,
};

// The employer's advance schedules (PHASES.md P1-X2 and P1-C5): each payday's deduction list
// and the deductions coming up. Only their own staff.
export default function EmployerDeductions({ schedules, upcoming }: Props) {
    return (
        <EmployerLayout title={deductionsText.heading}>
            <div className="space-y-10">
                <div className="space-y-2">
                    <h1 className="text-page-title text-ink">{deductionsText.heading}</h1>
                    <p className="text-body text-ink">{deductionsText.intro}</p>
                </div>

                <section aria-labelledby="lists-heading" className="space-y-4">
                    <h2 id="lists-heading" className="text-section-heading text-ink">
                        {deductionsText.listsHeading}
                    </h2>
                    <p className="text-body text-ink">{deductionsText.listsIntro}</p>
                    {schedules.length === 0 ? (
                        <p className="rounded-lg border border-border bg-white p-6 text-body text-ink">
                            {deductionsText.listsEmpty}
                        </p>
                    ) : (
                        schedules.map((schedule) => (
                            <section
                                key={schedule.id}
                                aria-labelledby={`payday-${String(schedule.id)}`}
                                className="space-y-3"
                            >
                                <h3 id={`payday-${String(schedule.id)}`} className="text-card-heading text-ink">
                                    {`${deductionsText.payday} ${schedule.payday}`}
                                </h3>
                                <DeductionTable
                                    lines={schedule.lines}
                                    headings={headings}
                                    of={deductionsText.of}
                                    total={{ label: deductionsText.total, value: schedule.total }}
                                />
                            </section>
                        ))
                    )}
                </section>

                <section aria-labelledby="upcoming-heading" className="space-y-4">
                    <h2 id="upcoming-heading" className="text-section-heading text-ink">
                        {deductionsText.upcomingHeading}
                    </h2>
                    <p className="text-body text-ink">{deductionsText.upcomingIntro}</p>
                    {upcoming.length === 0 ? (
                        <p className="rounded-lg border border-border bg-white p-6 text-body text-ink">
                            {deductionsText.upcomingEmpty}
                        </p>
                    ) : (
                        <DeductionTable
                            lines={upcoming}
                            headings={{ ...headings, due: deductionsText.dueColumn }}
                            of={deductionsText.of}
                        />
                    )}
                </section>
            </div>
        </EmployerLayout>
    );
}
