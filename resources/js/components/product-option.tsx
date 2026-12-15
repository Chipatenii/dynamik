type Detail = {
    label: string;
    value: string;
};

type Props = {
    title: string;
    details: Detail[];
    requirementsHeading: string;
    requirements: string[];
};

// One column of a CONTENT.md comparison table, shown as a card with its requirements list.
export function ProductOption({ title, details, requirementsHeading, requirements }: Props) {
    return (
        <article className="rounded-md border border-border bg-white p-4 md:p-6">
            <h2 className="text-card-heading text-ink">{title}</h2>
            <dl className="mt-4 space-y-4">
                {details.map((detail) => (
                    <div key={detail.label}>
                        <dt className="text-body text-ink-muted">{detail.label}</dt>
                        <dd className="mt-1 text-body text-ink">{detail.value}</dd>
                    </div>
                ))}
            </dl>
            <h3 className="mt-6 text-body font-bold text-ink">{requirementsHeading}</h3>
            <ul className="mt-3 list-disc space-y-2 pl-6 text-body text-ink">
                {requirements.map((requirement) => (
                    <li key={requirement}>{requirement}</li>
                ))}
            </ul>
        </article>
    );
}
