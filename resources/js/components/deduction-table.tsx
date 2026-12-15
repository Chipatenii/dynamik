import { ResponsiveTable } from '@/components/responsive-table';
type Line = {
    id: number;
    name: string;
    employeeNumber: string | null;
    instalment: number;
    of: number | null;
    amount: string | null;
    dueDate?: string;
};

// One deduction list, or the deductions coming up, for staff and employers (PHASES.md P1-C5).
export function DeductionTable({
    lines,
    headings,
    of,
    total,
}: {
    lines: Line[];
    headings: { name: string; number: string; instalment: string; amount: string; due?: string };
    of: string;
    total?: { label: string; value: string | null };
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
                { heading: headings.amount, format: 'number', render: (line) => line.amount },
            ]}
            total={total}
        />
    );
}
