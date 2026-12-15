import { Clock3, Wallet } from 'lucide-react';

type Fact = {
    label: string;
    value: string;
};

export function FactList({ facts, compact = false }: { facts: Fact[]; compact?: boolean }) {
    return (
        <dl className={`grid gap-4 ${compact ? 'grid-cols-2' : 'sm:grid-cols-2 md:grid-cols-1 lg:grid-cols-2'}`}>
            {facts.map((fact, index) => {
                const Icon = index === 0 ? Wallet : Clock3;
                return (
                    <div key={fact.label}>
                        <dt className="flex items-center gap-2 text-caption text-ink-muted">
                            <Icon aria-hidden="true" className="size-4 shrink-0 text-emerald-dark" />
                            {fact.label}
                        </dt>
                        <dd
                            className={`mt-1 text-pretty ${compact ? 'text-card-heading text-emerald-dark' : 'text-body text-ink'}`}
                        >
                            {fact.value}
                        </dd>
                    </div>
                );
            })}
        </dl>
    );
}
