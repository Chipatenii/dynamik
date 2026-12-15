type Fact = {
    label: string;
    value: string;
};

// Key facts such as Amount and Turnaround, label above value.
export function FactList({ facts }: { facts: Fact[] }) {
    return (
        <dl className="grid gap-6 md:grid-cols-2">
            {facts.map((fact) => (
                <div key={fact.label} className="rounded-md border border-border bg-white p-4 md:p-6">
                    <dt className="text-body text-ink-muted">{fact.label}</dt>
                    <dd className="mt-1 text-card-heading text-ink">{fact.value}</dd>
                </div>
            ))}
        </dl>
    );
}
