import { Link } from '@inertiajs/react';
import { Pager } from '@/components/pager';
import { deductionsText, kycReviewText } from '@/content/admin';
import AdminLayout from '@/layouts/admin-layout';
import type { Paginated } from '@/types/pagination';

type Row = { id: number; employer: string; payday: string; lines: number; total: string | null };

const cell = 'border-b border-border px-4 py-3 text-left align-top';

// Each payroll employer's deduction lists (PHASES.md P1-C5).
export default function Deductions({ schedules }: { schedules: Paginated<Row> }) {
    return (
        <AdminLayout title={deductionsText.heading}>
            <div className="space-y-6">
                <h1 className="text-page-title text-ink">{deductionsText.heading}</h1>
                <p className="text-body text-ink">{deductionsText.intro}</p>
                {schedules.data.length === 0 ? (
                    <p className="rounded-lg border border-border bg-white p-6 text-body text-ink">
                        {deductionsText.empty}
                    </p>
                ) : (
                    <div className="overflow-x-auto rounded-lg border border-border bg-white">
                        <table className="w-full text-body text-ink">
                            <thead>
                                <tr>
                                    {[
                                        deductionsText.employerColumn,
                                        deductionsText.paydayColumn,
                                        deductionsText.linesColumn,
                                        deductionsText.totalColumn,
                                        '',
                                    ].map((heading, index) => (
                                        <th key={index} scope="col" className={`${cell} font-semibold`}>
                                            {heading}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {schedules.data.map((row) => (
                                    <tr key={row.id}>
                                        <td className={cell}>{row.employer}</td>
                                        <td className={`${cell} tabular-nums`}>{row.payday}</td>
                                        <td className={`${cell} tabular-nums`}>{row.lines}</td>
                                        <td className={`${cell} tabular-nums`}>{row.total}</td>
                                        <td className={cell}>
                                            <Link
                                                href={route('admin.deductions.show', row.id)}
                                                className="inline-flex min-h-11 items-center text-emerald underline underline-offset-4 hover:text-emerald-dark"
                                            >
                                                {deductionsText.openLink}
                                            </Link>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <Pager
                    previous={schedules.prev_page_url}
                    next={schedules.next_page_url}
                    previousLabel={kycReviewText.previous}
                    nextLabel={kycReviewText.next}
                />
            </div>
        </AdminLayout>
    );
}
