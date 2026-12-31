import { Link } from '@inertiajs/react';
import type { Key, ReactNode } from 'react';

type Column<Row> = {
    heading: string;
    format?: 'title' | 'number' | 'date' | 'action';
    render: (row: Row) => ReactNode;
};

type Props<Row> = {
    rows: Row[];
    rowKey: (row: Row) => Key;
    columns: (Column<Row> | false)[];
    total?: { label: string; value: string | null };
};

export function RecordLink({ href, children }: { href: string; children: ReactNode }) {
    return (
        <Link
            href={href}
            className="action-button inline-flex min-h-11 items-center justify-center rounded-md border border-emerald px-4 py-2 text-center font-semibold text-emerald-dark hover:bg-emerald-tint focus-visible:outline-2 focus-visible:outline-emerald"
        >
            {children}
        </Link>
    );
}

// A single set of cells and actions. Narrow containers display each row as a labelled card.
// Keep explicit table roles when CSS switches the display type for mobile screen readers.
export function ResponsiveTable<Row>({ rows, rowKey, columns, total }: Props<Row>) {
    const visible = columns.filter((column) => column !== false);
    return (
        <div className="record-list">
            <table role="table" className="w-full text-left text-body text-ink">
                <thead role="rowgroup">
                    <tr role="row">
                        {visible.map(({ heading, format }) => (
                            <th key={heading} scope="col" role="columnheader" data-format={format}>
                                {heading}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody role="rowgroup">
                    {rows.map((row) => (
                        <tr key={rowKey(row)} role="row">
                            {visible.map(({ heading, format, render }) => (
                                <td key={heading} role="cell" data-format={format}>
                                    <span aria-hidden="true" className="record-label text-caption text-ink-muted">
                                        {heading}
                                    </span>
                                    <div className="min-w-0 wrap-anywhere">{render(row)}</div>
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
                {total && (
                    <tfoot role="rowgroup">
                        <tr role="row">
                            <th scope="row" role="rowheader" colSpan={visible.length - 1}>
                                {total.label}
                            </th>
                            <td role="cell" data-format="number">
                                {total.value}
                            </td>
                        </tr>
                    </tfoot>
                )}
            </table>
        </div>
    );
}
