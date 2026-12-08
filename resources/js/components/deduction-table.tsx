type Line = {
    id: number;
    name: string;
    employeeNumber: string | null;
    instalment: number;
    of: number | null;
    amount: string | null;
    dueDate?: string;
};

const cell = 'border-b border-border px-4 py-3 text-left align-top';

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
        <div className="overflow-x-auto rounded-lg border border-border bg-white">
            <table className="w-full text-body text-ink">
                <thead>
                    <tr>
                        {[
                            headings.name,
                            headings.number,
                            ...(headings.due === undefined ? [] : [headings.due]),
                            headings.instalment,
                            headings.amount,
                        ].map((heading) => (
                            <th key={heading} scope="col" className={`${cell} font-semibold`}>
                                {heading}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {lines.map((line) => (
                        <tr key={line.id}>
                            <td className={`${cell} wrap-anywhere`}>{line.name}</td>
                            <td className={cell}>{line.employeeNumber}</td>
                            {headings.due !== undefined && <td className={`${cell} tabular-nums`}>{line.dueDate}</td>}
                            <td className={`${cell} tabular-nums`}>
                                {line.of === null
                                    ? line.instalment
                                    : `${String(line.instalment)} ${of} ${String(line.of)}`}
                            </td>
                            <td className={`${cell} whitespace-nowrap tabular-nums`}>{line.amount}</td>
                        </tr>
                    ))}
                </tbody>
                {total !== undefined && (
                    <tfoot>
                        <tr>
                            <th
                                scope="row"
                                colSpan={headings.due === undefined ? 3 : 4}
                                className="px-4 py-3 text-left font-bold"
                            >
                                {total.label}
                            </th>
                            <td className="px-4 py-3 font-bold whitespace-nowrap tabular-nums">{total.value}</td>
                        </tr>
                    </tfoot>
                )}
            </table>
        </div>
    );
}
