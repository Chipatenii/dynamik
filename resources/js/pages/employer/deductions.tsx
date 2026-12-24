import { useForm, usePage } from '@inertiajs/react';
import { ReasonForm } from '@/components/admin/reason-form';
import { useConfirm } from '@/components/confirm-dialog';
import { type DeductionLine, DeductionTable } from '@/components/deduction-table';
import { OnHoldNotice, type PaydayPayment, PaymentSection } from '@/components/employer/payment-section';
import { StatusMessage } from '@/components/form/status-message';
import { SubmitButton } from '@/components/form/submit-button';
import { ListMessage, PageHeading } from '@/components/page-heading';
import { deductionsText, employeeConfirmText, employerPaymentText } from '@/content/employer';
import EmployerLayout from '@/layouts/employer-layout';

type Props = {
    owed: string;
    credit: string | null;
    onHold: boolean;
    maxFileMegabytes: number;
    schedules: {
        id: number;
        payday: string;
        total: string | null;
        // Payday has come, so the employer can answer.
        open: boolean;
        waiting: number;
        lines: DeductionLine[];
        payment: PaydayPayment;
    }[];
    upcoming: (DeductionLine & { dueDate: string })[];
};

const headings = {
    name: deductionsText.nameColumn,
    number: deductionsText.numberColumn,
    instalment: deductionsText.instalmentColumn,
    amount: deductionsText.amountColumn,
};

// A step with nothing to type, confirmed first (PHASES.md P1-R2).
function ConfirmButton({
    label,
    action,
    confirming,
    name,
}: {
    label: string;
    action: string;
    confirming: string;
    name?: string;
}) {
    const form = useForm({});
    const { ask, dialog } = useConfirm();

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                ask({ action: confirming, name, button: label, final: true }, () => {
                    form.post(action, { preserveScroll: true });
                });
            }}
        >
            <SubmitButton processing={form.processing}>{label}</SubmitButton>
            {dialog}
        </form>
    );
}

// The employer's advance schedules (PHASES.md P1-X2 and P1-C5): what they owe, each payday's
// deduction list with who was deducted (P2-E1), and the deductions coming up. Only their own
// staff.
export default function EmployerDeductions({ owed, credit, onHold, maxFileMegabytes, schedules, upcoming }: Props) {
    const { errors } = usePage().props as { errors: Record<string, string | undefined> };

    return (
        <EmployerLayout title={deductionsText.heading}>
            <div className="space-y-10">
                <PageHeading title={deductionsText.heading} intro={deductionsText.intro} />
                <StatusMessage />
                {onHold && <OnHoldNotice />}
                {errors.deduction !== undefined && (
                    <p role="alert" className="rounded-md border border-danger bg-white p-4 text-body text-danger">
                        {errors.deduction}
                    </p>
                )}

                <section aria-labelledby="owed-heading" className="rounded-lg border border-border bg-white p-4 md:p-6">
                    <h2 id="owed-heading" className="text-card-heading text-ink">
                        {deductionsText.owedLabel}
                    </h2>
                    <p className="text-amount text-ink tabular-nums">{owed}</p>
                    {credit !== null && (
                        <p className="text-body text-ink">{`${employerPaymentText.creditLabel} ${credit}`}</p>
                    )}
                    <p className="text-body text-ink">{deductionsText.owedIntro}</p>
                </section>

                <section aria-labelledby="lists-heading" className="space-y-4">
                    <h2 id="lists-heading" className="text-section-heading text-ink">
                        {deductionsText.listsHeading}
                    </h2>
                    <p className="text-body text-ink">{deductionsText.listsIntro}</p>
                    {schedules.length === 0 ? (
                        <ListMessage>{deductionsText.listsEmpty}</ListMessage>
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
                                {schedule.open && schedule.waiting > 0 && (
                                    <>
                                        <p className="text-body text-ink">{deductionsText.answerIntro}</p>
                                        <ConfirmButton
                                            label={deductionsText.confirmRemaining}
                                            action={route('employer.deductions.confirm-remaining', schedule.id)}
                                            confirming={employeeConfirmText.deductedRemaining}
                                        />
                                    </>
                                )}
                                <DeductionTable
                                    lines={schedule.lines}
                                    headings={headings}
                                    of={deductionsText.of}
                                    total={{ label: deductionsText.total, value: schedule.total }}
                                    answers={
                                        schedule.open
                                            ? {
                                                  heading: deductionsText.answerColumn,
                                                  labels: deductionsText.answer,
                                                  action: (line, answer) =>
                                                      answer === 'waiting' && (
                                                          <>
                                                              <ConfirmButton
                                                                  label={deductionsText.confirm}
                                                                  action={route('employer.deductions.confirm', line.id)}
                                                                  confirming={employeeConfirmText.deducted}
                                                                  name={line.name}
                                                              />
                                                              <ReasonForm
                                                                  label={deductionsText.missed}
                                                                  fieldLabel={deductionsText.missedReasonLabel}
                                                                  cancelLabel={deductionsText.cancel}
                                                                  action={route('employer.deductions.missed', line.id)}
                                                                  confirmation={{
                                                                      action: employeeConfirmText.missed,
                                                                      name: line.name,
                                                                      final: true,
                                                                  }}
                                                              />
                                                          </>
                                                      ),
                                              }
                                            : undefined
                                    }
                                />
                                <PaymentSection
                                    scheduleId={schedule.id}
                                    payment={schedule.payment}
                                    maxFileMegabytes={maxFileMegabytes}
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
                        <ListMessage>{deductionsText.upcomingEmpty}</ListMessage>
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
