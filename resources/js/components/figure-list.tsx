// A list of labelled figures, such as an offer's charges summary (CONTENT.md section 11).
// Amounts arrive already formatted by the server's one money formatter.
export function FigureList({ rows }: { rows: [string, string | null][] }) {
    return (
        <dl className="divide-y divide-border">
            {rows
                .filter(([, value]) => value !== null)
                .map(([label, value]) => (
                    <div key={label} className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 py-3">
                        <dt className="text-body text-ink">{label}</dt>
                        <dd className="text-body font-semibold text-ink tabular-nums">{value}</dd>
                    </div>
                ))}
        </dl>
    );
}
