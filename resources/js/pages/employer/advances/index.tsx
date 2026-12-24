import { Link } from '@inertiajs/react';
import { ButtonLink } from '@/components/button-link';
import { FigureList } from '@/components/figure-list';
import { StatusMessage } from '@/components/form/status-message';
import { ListMessage, PageHeading } from '@/components/page-heading';
import { Pager } from '@/components/pager';
import { StatusBadge } from '@/components/status-badge';
import { advanceRequestsText } from '@/content/employer';
import EmployerLayout from '@/layouts/employer-layout';
import { type AdvanceRequest, outcomeTone, repaymentPeriod } from '@/types/advance-request';
import type { Paginated } from '@/types/pagination';

type Props = {
    show: 'waiting' | 'all';
    advances: Paginated<AdvanceRequest>;
};

const focusRing = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald';

// The staff's advances waiting for the employer (PHASES.md P2-X1). Cards rather than a table,
// so each request is easy to open on a phone.
export default function AdvanceRequests({ show, advances }: Props) {
    const tab = (value: 'waiting' | 'all', label: string) => (
        <Link
            href={route('employer.advances.index', value === 'all' ? { show: 'all' } : {})}
            aria-current={show === value ? 'page' : undefined}
            className={`inline-flex min-h-11 items-center rounded-md border px-4 text-body ${focusRing} ${
                show === value ? 'border-emerald bg-emerald-tint text-ink' : 'border-border bg-white text-ink'
            }`}
        >
            {label}
        </Link>
    );

    return (
        <EmployerLayout title={advanceRequestsText.heading}>
            <div className="max-w-4xl space-y-6">
                <PageHeading title={advanceRequestsText.heading} intro={advanceRequestsText.intro} />
                <StatusMessage />
                <nav className="flex flex-wrap gap-3">
                    {tab('waiting', advanceRequestsText.showWaiting)}
                    {tab('all', advanceRequestsText.showAll)}
                </nav>
                {advances.data.length === 0 && (
                    <ListMessage>
                        {show === 'waiting' ? advanceRequestsText.empty : advanceRequestsText.emptyAll}
                    </ListMessage>
                )}
                <ul className="space-y-4">
                    {advances.data.map((advance) => (
                        <li key={advance.id} className="space-y-4 rounded-lg border border-border bg-white p-4 md:p-6">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <h2 className="text-card-heading wrap-anywhere text-ink">{advance.name}</h2>
                                <StatusBadge tone={outcomeTone[advance.outcome]}>
                                    {advanceRequestsText.outcome[advance.outcome]}
                                </StatusBadge>
                            </div>
                            <FigureList
                                rows={[
                                    [advanceRequestsText.numberLabel, advance.employeeNumber],
                                    [advanceRequestsText.amountLabel, advance.amount],
                                    [advanceRequestsText.periodLabel, repaymentPeriod(advance.months)],
                                    [advanceRequestsText.repaymentDateLabel, advance.repaymentDate],
                                    [advanceRequestsText.appliedLabel, advance.appliedOn],
                                ]}
                            />
                            <ButtonLink
                                href={route('employer.advances.show', advance.id)}
                                variant={advance.outcome === 'waiting' ? 'primary' : 'secondary'}
                            >
                                {advance.outcome === 'waiting' ? advanceRequestsText.review : advanceRequestsText.view}
                            </ButtonLink>
                        </li>
                    ))}
                </ul>
                <Pager
                    previous={advances.prev_page_url}
                    next={advances.next_page_url}
                    previousLabel={advanceRequestsText.previous}
                    nextLabel={advanceRequestsText.next}
                />
            </div>
        </EmployerLayout>
    );
}
