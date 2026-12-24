import { Link, usePage } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { ReasonForm } from '@/components/admin/reason-form';
import { type EmployerPayment, RemittancePanel } from '@/components/admin/remittance-panel';
import { type DeductionLine, DeductionTable } from '@/components/deduction-table';
import { FigureList } from '@/components/figure-list';
import { StatusMessage } from '@/components/form/status-message';
import { adminConfirmText, deductionsText, remittancesText } from '@/content/admin';
import AdminLayout from '@/layouts/admin-layout';

type Props = {
    schedule: {
        id: number;
        employer: string;
        payday: string;
        total: string | null;
        lines: DeductionLine[];
    };
    owed: string;
    credit: string | null;
    canCorrect: boolean;
    payment: EmployerPayment;
};

// One employer's deduction list for one payday (PHASES.md P1-C5), with the employer's answers
// and what they owe. Accounts correct a wrong answer (P2-E1).
export default function DeductionShow({ schedule, owed, credit, canCorrect, payment }: Props) {
    const { errors } = usePage().props as { errors: Record<string, string | undefined> };

    return (
        <AdminLayout title={`${deductionsText.heading} ${schedule.employer}`}>
            <div className="space-y-6">
                <Link
                    href={route('admin.deductions.index')}
                    className="inline-flex min-h-11 items-center gap-2 text-body text-emerald-dark underline underline-offset-4 hover:text-ink"
                >
                    <ArrowLeft aria-hidden="true" className="size-4 shrink-0" />
                    {deductionsText.back}
                </Link>
                <div>
                    <h1 className="text-page-title wrap-anywhere text-ink">{schedule.employer}</h1>
                    <p className="text-body text-ink">{`${deductionsText.paydayColumn} ${schedule.payday}`}</p>
                </div>
                <StatusMessage />
                {errors.deduction !== undefined && (
                    <p role="alert" className="rounded-md border border-danger bg-white p-4 text-body text-danger">
                        {errors.deduction}
                    </p>
                )}
                <div className="rounded-lg border border-border bg-white px-4 md:px-6">
                    <FigureList
                        rows={[
                            [deductionsText.owedLabel, owed],
                            [remittancesText.creditLabel, credit],
                        ]}
                    />
                </div>
                <RemittancePanel scheduleId={schedule.id} employer={schedule.employer} payment={payment} />
                <DeductionTable
                    lines={schedule.lines}
                    headings={{
                        name: deductionsText.nameColumn,
                        number: deductionsText.numberColumn,
                        instalment: deductionsText.instalmentColumn,
                        amount: deductionsText.amountColumn,
                    }}
                    of={deductionsText.of}
                    total={{ label: deductionsText.total, value: schedule.total }}
                    answers={{
                        heading: deductionsText.answerColumn,
                        labels: deductionsText.answer,
                        action: (line, answer) =>
                            canCorrect &&
                            answer !== 'waiting' && (
                                <ReasonForm
                                    key={answer}
                                    label={
                                        answer === 'deducted'
                                            ? deductionsText.correctToMissed
                                            : deductionsText.correctToDeducted
                                    }
                                    fieldLabel={deductionsText.correctReasonLabel}
                                    cancelLabel={deductionsText.cancel}
                                    action={route('admin.deductions.correct', [
                                        line.id,
                                        answer === 'deducted' ? 'missed' : 'deducted',
                                    ])}
                                    confirmation={{ action: adminConfirmText.correctDeduction, name: line.name }}
                                />
                            ),
                    }}
                />
            </div>
        </AdminLayout>
    );
}
