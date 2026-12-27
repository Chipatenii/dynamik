import { router, usePage } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useId, useState } from 'react';
import { SelectField } from '@/components/form/select-field';
import { SubmitButton } from '@/components/form/submit-button';
import { TextField } from '@/components/form/text-field';
import { ListMessage, PageHeading } from '@/components/page-heading';
import { Pager } from '@/components/pager';
import { ResponsiveTable } from '@/components/responsive-table';
import { StatusFilter } from '@/components/status-filter';
import { kycReviewText, reportsText } from '@/content/admin';
import AdminLayout from '@/layouts/admin-layout';
import type { Paginated } from '@/types/pagination';

type ColumnFormat = 'text' | 'label' | 'number' | 'date' | 'money';

type Filters = { from: string; to: string; employer: string };

type Props = {
    report: string;
    reports: { value: string; label: string }[];
    heading: string;
    intro: string;
    filters: Filters;
    employers: { value: string; label: string }[];
    columns: { key: string; heading: string; format: ColumnFormat }[];
    totals: { label: string; value: string }[];
    rows: Paginated<Record<string, string>>;
    downloads: { excel: string | null; pdf: string | null };
};

// The dates and the employer. Mounted again for each report, as each starts on its own dates.
function FilterForm({ report, filters, employers }: Pick<Props, 'report' | 'filters' | 'employers'>) {
    const id = useId();
    const { errors } = usePage().props;
    const [values, setValues] = useState(filters);
    const [loading, setLoading] = useState(false);
    const set = (name: keyof Filters) => (value: string) => {
        setValues({ ...values, [name]: value });
    };

    function show() {
        const query = Object.fromEntries(Object.entries(values).filter(([, value]) => value !== ''));
        router.get(route('admin.reports.index', { report }), query, {
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                setLoading(true);
            },
            onFinish: () => {
                setLoading(false);
            },
        });
    }

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                show();
            }}
            noValidate
            className="grid items-start gap-4 rounded-lg border border-border bg-white p-4 sm:grid-cols-2 md:p-6 lg:grid-cols-3"
        >
            <TextField
                id={`${id}-from`}
                name="from"
                type="date"
                label={reportsText.fromLabel}
                value={values.from}
                onChange={set('from')}
                error={errors.from}
            />
            <TextField
                id={`${id}-to`}
                name="to"
                type="date"
                label={reportsText.toLabel}
                value={values.to}
                onChange={set('to')}
                error={errors.to}
            />
            <SelectField
                id={`${id}-employer`}
                name="employer"
                label={reportsText.employerLabel}
                value={values.employer}
                options={employers}
                onChange={set('employer')}
                placeholder={reportsText.allEmployers}
                error={errors.employer}
            />
            <div className="sm:col-span-full">
                <SubmitButton processing={loading}>{reportsText.showButton}</SubmitButton>
            </div>
        </form>
    );
}

// A plain link, as the browser saves the file and the page stays as it is.
function DownloadLink({ href, children }: { href: string; children: string }) {
    return (
        <a
            href={href}
            download
            className="inline-flex min-h-11 items-center gap-2 rounded-md border border-emerald bg-white px-4 text-body text-emerald hover:border-emerald-dark hover:text-emerald-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald"
        >
            <Download aria-hidden="true" className="size-5 shrink-0" />
            {children}
        </a>
    );
}

const tableFormat = { text: undefined, label: undefined, number: 'number', date: 'date', money: 'number' } as const;

// The staff reports (PHASES.md P2-14). The server words every heading and amount, so the
// screen, the Excel file and the PDF always say the same.
export default function Reports(props: Props) {
    const { report, rows, columns, totals, downloads } = props;

    return (
        <AdminLayout title={props.heading}>
            <div className="space-y-6">
                <PageHeading title={props.heading} intro={props.intro} />
                <StatusFilter
                    label={reportsText.reportLabel}
                    options={props.reports.map(({ value, label }) => ({
                        label,
                        selected: value === report,
                        href: route('admin.reports.index', { report: value }),
                    }))}
                />
                <FilterForm key={report} report={report} filters={props.filters} employers={props.employers} />
                <dl
                    aria-label={reportsText.totalsLabel}
                    className="grid gap-4 rounded-lg border border-border bg-white p-4 sm:grid-cols-2 md:p-6 lg:grid-cols-4"
                >
                    {totals.map(({ label, value }) => (
                        <div key={label} className="min-w-0">
                            <dt className="text-body text-ink-muted">{label}</dt>
                            <dd className="text-body font-semibold text-ink tabular-nums">{value}</dd>
                        </div>
                    ))}
                </dl>
                {rows.data.length === 0 ? (
                    <ListMessage>{reportsText.empty}</ListMessage>
                ) : (
                    <>
                        <div className="flex flex-wrap items-center gap-3">
                            {downloads.excel !== null && (
                                <DownloadLink href={downloads.excel}>{reportsText.downloadExcel}</DownloadLink>
                            )}
                            {downloads.pdf !== null && (
                                <DownloadLink href={downloads.pdf}>{reportsText.downloadPdf}</DownloadLink>
                            )}
                            {(downloads.excel === null || downloads.pdf === null) && (
                                <p className="text-body text-ink-muted">{reportsText.tooManyRows}</p>
                            )}
                        </div>
                        <ResponsiveTable
                            rows={rows.data.map((row, index) => ({ row, index }))}
                            rowKey={({ index }) => index}
                            columns={columns.map(({ key, heading, format }) => ({
                                heading,
                                format: tableFormat[format],
                                // Our own words never break in the middle.
                                render: ({ row }: { row: Record<string, string> }) =>
                                    format === 'label' ? <span className="wrap-normal">{row[key]}</span> : row[key],
                            }))}
                        />
                    </>
                )}
                <Pager
                    previous={rows.prev_page_url}
                    next={rows.next_page_url}
                    previousLabel={kycReviewText.previous}
                    nextLabel={kycReviewText.next}
                />
            </div>
        </AdminLayout>
    );
}
