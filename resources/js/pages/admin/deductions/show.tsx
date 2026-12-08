import { Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { DeductionTable } from '@/components/deduction-table';
import { deductionsText } from '@/content/admin';
import AdminLayout from '@/layouts/admin-layout';

type Props = {
    schedule: {
        id: number;
        employer: string;
        payday: string;
        total: string | null;
        lines: {
            id: number;
            name: string;
            employeeNumber: string | null;
            instalment: number;
            of: number | null;
            amount: string | null;
        }[];
    };
};

// One employer's deduction list for one payday (PHASES.md P1-C5).
export default function DeductionShow({ schedule }: Props) {
    return (
        <AdminLayout title={`${deductionsText.heading} ${schedule.employer}`}>
            <div className="space-y-6">
                <Link
                    href={route('admin.deductions.index')}
                    className="inline-flex min-h-11 items-center gap-2 text-body text-emerald-dark underline underline-offset-4 hover:text-ink"
                >
                    <ArrowLeft aria-hidden="true" className="size-4 shrink-0" />
                    {deductionsText.back}
                </Link>
                <div>
                    <h1 className="text-page-title wrap-anywhere text-ink">{schedule.employer}</h1>
                    <p className="text-body text-ink">{`${deductionsText.paydayColumn} ${schedule.payday}`}</p>
                </div>
                <DeductionTable
                    lines={schedule.lines}
                    headings={{
                        name: deductionsText.nameColumn,
                        number: deductionsText.numberColumn,
                        instalment: deductionsText.instalmentColumn,
                        amount: deductionsText.amountColumn,
                    }}
                    of={deductionsText.of}
                    total={{ label: deductionsText.total, value: schedule.total }}
                />
            </div>
        </AdminLayout>
    );
}
