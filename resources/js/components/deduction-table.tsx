import type { ReactNode } from 'react';
import { ResponsiveTable } from '@/components/responsive-table';
import { type BadgeTone, StatusBadge } from '@/components/status-badge';

export type DeductionLine = {
    id: number;
    name: string;
    employeeNumber: string | null;
    instalment: number;
    of: number | null;
    amount: string | null;
    dueDate?: string;
    answer?: DeductionAnswer;
    reason?: string | null;
};

export type DeductionAnswer = 'waiting' | 'deducted' | 'missed';

const answerTone: Record<DeductionAnswer, BadgeTone> = { waiting: 'info', deducted: 'success', missed: 'danger' };

// One deduction list, or the deductions coming up, for staff and employers (PHASES.md P1-C5).
export function DeductionTable({
    lines,
    headings,
    of,
    total,
    answers,
}: {
    lines: DeductionLine[];
    headings: { name: string; number: string; instalment: string; amount: string; due?: string };
    of: string;
    total?: { label: string; value: string | null };
    // What the employer said about each line, and the buttons to answer or correct it.
    answers?: {
        heading: string;
        labels: Record<DeductionAnswer, string>;
        action: (line: DeductionLine, answer: DeductionAnswer) => ReactNode;
    };
}) {
    return (
        <ResponsiveTable
            rows={lines}
            rowKey={(row) => row.id}
            columns={[
                { heading: headings.name, format: 'title', render: (line) => line.name },
                { heading: headings.number, render: (line) => line.employeeNumber },
                headings.due !== undefined && { heading: headings.due, format: 'date', render: (line) => line.dueDate },
                {
                    heading: headings.instalment,
                    render: (line) => (line.of === null ? line.instalment : [line.instalment, of, line.of].join(' ')),
                },
                answers !== undefined && {
                    heading: answers.heading,
                    render: (line) =>
                        line.answer !== undefined && (
                            <div className="space-y-3">
                                <StatusBadge tone={answerTone[line.answer]}>{answers.labels[line.answer]}</StatusBadge>
                                {line.reason !== null && (
                                    <p className="text-caption wrap-anywhere text-ink-muted">{line.reason}</p>
                                )}
                                {answers.action(line, line.answer)}
                            </div>
                        ),
                },
                { heading: headings.amount, format: 'number', render: (line) => line.amount },
            ]}
            total={total}
        />
    );
}
