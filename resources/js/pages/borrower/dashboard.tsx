import { Link } from '@inertiajs/react';
import { Circle, CircleAlert, CircleCheck, Clock, type LucideIcon } from 'lucide-react';
import { ButtonLink } from '@/components/button-link';
import { ContactLinks } from '@/components/contact-links';
import { PageSection } from '@/components/page-section';
import { type BadgeTone, StatusBadge } from '@/components/status-badge';
import { accountText, advanceText, applyText, dashboardText, helpText, setupText } from '@/content/borrower';
import { documentsText, kycPanelText, kycStatusText } from '@/content/kyc';
import BorrowerLayout from '@/layouts/borrower-layout';
import { type AdvanceSummary, advanceStatusTone } from '@/types/advance';
import { type AccountStatus, accountStatusTone, type DocumentType, type KycStatus, kycStatusTone } from '@/types/kyc';

type DocumentState = 'accepted' | 'waiting' | 'complete' | 'rejected' | 'needed';

type Props = {
    account: {
        name: string;
        phone: string | null;
        email: string | null;
        employer: string | null;
        employeeNumber: string | null;
        status: AccountStatus;
        reason: string | null;
    };
    kycStatus: KycStatus;
    setup: {
        registeredOn: string | null;
        employerConfirmedOn: string | null;
        lenderConfirmedOn: string | null;
    };
    documents: Record<DocumentType, DocumentState>;
    advances: AdvanceSummary[];
    canApply: boolean;
};

type StepState = 'done' | 'todo' | 'waiting' | 'later';

const panel = 'rounded-lg border border-border bg-white p-4 md:p-6';

const documentOrder: DocumentType[] = ['nrc', 'payslip', 'bank_statement', 'proof_of_residence'];

// Every state has its own word, so the badge never relies on colour alone.
const documentBadge: Record<DocumentState, { label: string; tone: BadgeTone }> = {
    accepted: { label: documentsText.review.accepted, tone: 'success' },
    waiting: { label: documentsText.review.pending, tone: 'info' },
    complete: { label: documentsText.complete, tone: 'success' },
    rejected: { label: documentsText.review.rejected, tone: 'danger' },
    needed: { label: documentsText.needed, tone: 'neutral' },
};

const stepIcon: Record<StepState, { icon: LucideIcon; className: string }> = {
    done: { icon: CircleCheck, className: 'text-emerald-dark' },
    todo: { icon: CircleAlert, className: 'text-ink' },
    waiting: { icon: Clock, className: 'text-ink-muted' },
    later: { icon: Circle, className: 'text-ink-muted' },
};

// The four steps to open an account, in the order of SYSTEM_DESIGN.md section 6.1. The
// documents and the employer's confirmation can happen in either order.
function setupSteps({ account, kycStatus, setup }: Props) {
    const documentsDone = kycStatus === 'submitted' || kycStatus === 'approved';
    const employerDone = setup.employerConfirmedOn !== null || account.status !== 'pending_employer';

    return [
        { key: 'account', label: setupText.steps.account, state: 'done' as StepState, date: setup.registeredOn },
        {
            key: 'documents',
            label: setupText.steps.documents,
            state: (documentsDone ? 'done' : 'todo') as StepState,
            date: null,
        },
        {
            key: 'employer',
            label: setupText.steps.employer,
            state: (employerDone ? 'done' : 'waiting') as StepState,
            date: setup.employerConfirmedOn,
        },
        {
            key: 'lender',
            label: setupText.steps.lender,
            state: (setup.lenderConfirmedOn !== null
                ? 'done'
                : account.status === 'pending_lender' && documentsDone
                  ? 'waiting'
                  : 'later') as StepState,
            date: setup.lenderConfirmedOn,
        },
    ];
}

function SetupTracker(props: Props) {
    const steps = setupSteps(props);
    const documentsDone = props.kycStatus === 'submitted' || props.kycStatus === 'approved';

    return (
        <section aria-labelledby="setup-heading" className={`${panel} space-y-4`}>
            <h2 id="setup-heading" className="text-card-heading text-ink">
                {setupText.heading}
            </h2>
            {/* The account message says we are checking the documents, so it waits until they are
                all in. Before that, the documents step and panel say what to do. */}
            {documentsDone && <p className="text-body text-ink">{accountText.message[props.account.status]}</p>}
            <ol className="space-y-0">
                {steps.map((step, index) => {
                    const { icon: Icon, className } = stepIcon[step.state];

                    return (
                        <li key={step.key} className="relative flex gap-4 pb-6 last:pb-0">
                            {index < steps.length - 1 && (
                                <span aria-hidden="true" className="absolute top-8 bottom-1 left-3 w-px bg-border" />
                            )}
                            <Icon aria-hidden="true" className={`size-6 shrink-0 ${className}`} />
                            <div>
                                <p className="text-body text-ink">{step.label}</p>
                                <p className="text-caption text-ink-muted">
                                    {step.state === 'done' && step.date !== null
                                        ? `${setupText.doneOn} ${step.date}`
                                        : setupText.state[step.state]}
                                </p>
                            </div>
                        </li>
                    );
                })}
            </ol>
        </section>
    );
}

// The borrower's advances, each with its status in words and a link to it (PHASES.md P1-C6).
function AdvanceList({ advances }: { advances: AdvanceSummary[] }) {
    return (
        <section aria-labelledby="advances-heading" className={`${panel} space-y-2`}>
            <h2 id="advances-heading" className="text-card-heading text-ink">
                {advanceText.listHeading}
            </h2>
            <ul className="divide-y divide-border">
                {advances.map((advance) => (
                    <li key={advance.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                        <div>
                            <p className="text-body font-semibold text-ink tabular-nums">{advance.amount}</p>
                            <p className="text-caption text-ink-muted">
                                {advance.months !== null
                                    ? `${String(advance.months)} ${advance.months === 1 ? advanceText.month : advanceText.months}`
                                    : `${advanceText.repayOn} ${advance.repaymentDate ?? ''}`}
                            </p>
                        </div>
                        <div className="flex flex-wrap items-center gap-3">
                            <StatusBadge tone={advanceStatusTone[advance.status]}>
                                {advanceText.status[advance.status]}
                            </StatusBadge>
                            <Link
                                href={route('borrower.advances.show', advance.id)}
                                className="inline-flex min-h-11 items-center text-body text-emerald-dark underline underline-offset-4 hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald"
                            >
                                {advanceText.open}
                            </Link>
                        </div>
                    </li>
                ))}
            </ul>
        </section>
    );
}

// The borrower's home in the app (PHASES.md P1-07). Phase 2 adds the outstanding balance and
// next repayment at the top, as BRAND_UI.md section 5 asks. Until then: the steps to open the
// account, where each document stands, the account details and how to reach Dynamik.
export default function Dashboard(props: Props) {
    const { account, kycStatus, documents } = props;
    const settingUp = account.status === 'pending_employer' || account.status === 'pending_lender';

    return (
        <BorrowerLayout title={dashboardText.heading}>
            <PageSection tone="surface" compact>
                <div className="mx-auto max-w-4xl space-y-6">
                    <h1 className="text-page-title text-ink">{dashboardText.heading}</h1>
                    {props.advances.length === 0 ? (
                        <p className={`${panel} text-body text-ink`}>{dashboardText.empty}</p>
                    ) : (
                        <AdvanceList advances={props.advances} />
                    )}

                    {props.canApply && (
                        <ButtonLink href={route('borrower.advances.apply')}>{applyText.heading}</ButtonLink>
                    )}
                    {/* An active account that cannot apply is held up on the employer's side. */}
                    {!props.canApply && account.status === 'active' && (
                        <p className={`${panel} text-body text-ink`}>{applyText.unavailable}</p>
                    )}

                    {settingUp && <SetupTracker {...props} />}

                    <div className="grid items-start gap-6 md:grid-cols-2">
                        <section aria-labelledby="documents-heading" className={`${panel} space-y-4`}>
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <h2 id="documents-heading" className="text-card-heading text-ink">
                                    {kycPanelText.heading}
                                </h2>
                                <StatusBadge tone={kycStatusTone[kycStatus]}>
                                    {kycStatusText.label[kycStatus]}
                                </StatusBadge>
                            </div>
                            <p className="text-body text-ink">{kycPanelText.message[kycStatus]}</p>
                            <ul className="divide-y divide-border">
                                {documentOrder.map((type) => (
                                    <li key={type} className="flex flex-wrap items-center justify-between gap-2 py-3">
                                        <span className="text-body text-ink">{documentsText.types[type].heading}</span>
                                        <StatusBadge tone={documentBadge[documents[type]].tone}>
                                            {documentBadge[documents[type]].label}
                                        </StatusBadge>
                                    </li>
                                ))}
                            </ul>
                            <ButtonLink
                                href={route('borrower.documents.index')}
                                variant={
                                    kycStatus === 'not_submitted' || kycStatus === 'rejected' ? 'primary' : 'secondary'
                                }
                            >
                                {kycPanelText.button[kycStatus]}
                            </ButtonLink>
                        </section>

                        <section aria-labelledby="account-heading" className={panel}>
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <h2 id="account-heading" className="text-card-heading text-ink">
                                    {accountText.heading}
                                </h2>
                                <StatusBadge tone={accountStatusTone[account.status]}>
                                    {accountText.status[account.status]}
                                </StatusBadge>
                            </div>
                            {!settingUp && (
                                <p className="mt-4 text-body text-ink">{accountText.message[account.status]}</p>
                            )}
                            {account.reason !== null &&
                                (account.status === 'rejected' || account.status === 'suspended') && (
                                    <p className="mt-2 text-body text-ink">
                                        <span className="font-semibold">{accountText.reasonLabel}</span>{' '}
                                        {account.reason}
                                    </p>
                                )}
                            <dl className="mt-4 space-y-4">
                                <div>
                                    <dt className="text-caption text-ink-muted">{accountText.nameLabel}</dt>
                                    <dd className="text-body wrap-anywhere text-ink">{account.name}</dd>
                                </div>
                                {account.employer !== null && (
                                    <div>
                                        <dt className="text-caption text-ink-muted">{accountText.employerLabel}</dt>
                                        <dd className="text-body text-ink">{account.employer}</dd>
                                    </div>
                                )}
                                {account.employeeNumber !== null && (
                                    <div>
                                        <dt className="text-caption text-ink-muted">
                                            {accountText.employeeNumberLabel}
                                        </dt>
                                        <dd className="text-body text-ink">{account.employeeNumber}</dd>
                                    </div>
                                )}
                                {account.phone !== null && (
                                    <div>
                                        <dt className="text-caption text-ink-muted">{accountText.phoneLabel}</dt>
                                        <dd className="text-body text-ink tabular-nums">{account.phone}</dd>
                                    </div>
                                )}
                                {account.email !== null && (
                                    <div>
                                        <dt className="text-caption text-ink-muted">{accountText.emailLabel}</dt>
                                        <dd className="text-body wrap-anywhere text-ink">{account.email}</dd>
                                    </div>
                                )}
                            </dl>
                        </section>
                    </div>

                    <section aria-labelledby="help-heading" className={`${panel} space-y-3`}>
                        <h2 id="help-heading" className="text-card-heading text-ink">
                            {helpText.heading}
                        </h2>
                        <p className="text-body text-ink">{helpText.text}</p>
                        <ContactLinks />
                    </section>
                </div>
            </PageSection>
        </BorrowerLayout>
    );
}
