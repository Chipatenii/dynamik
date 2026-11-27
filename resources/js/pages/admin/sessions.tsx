import { usePage } from '@inertiajs/react';
import { router } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { useState } from 'react';
import { StatusMessage } from '@/components/form/status-message';
import { StatusBadge } from '@/components/status-badge';
import { sessionsText } from '@/content/admin';
import AdminLayout from '@/layouts/admin-layout';

type SessionRow = {
    key: string;
    current: boolean;
    ipAddress: string | null;
    device: string;
    lastActive: string;
};

function EndButton({ sessionKey }: { sessionKey: string }) {
    const [processing, setProcessing] = useState(false);

    return (
        <button
            type="button"
            disabled={processing}
            aria-busy={processing}
            onClick={() => {
                router.delete(route('admin.sessions.destroy', sessionKey), {
                    preserveScroll: true,
                    onStart: () => {
                        setProcessing(true);
                    },
                    onFinish: () => {
                        setProcessing(false);
                    },
                });
            }}
            className="relative inline-flex min-h-11 items-center rounded-md border border-danger bg-white px-4 text-body text-danger focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald disabled:cursor-not-allowed disabled:border-border disabled:text-ink-muted"
        >
            <span className={processing ? 'opacity-0' : undefined}>{sessionsText.endButton}</span>
            {processing && (
                <LoaderCircle aria-hidden="true" className="absolute inset-x-0 mx-auto size-5 animate-spin" />
            )}
        </button>
    );
}

// SECURITY.md item 2: staff see and end their other sessions.
export default function Sessions({ sessions }: { sessions: SessionRow[] }) {
    const { errors } = usePage().props;

    return (
        <AdminLayout title={sessionsText.heading}>
            <div className="max-w-3xl space-y-6">
                <h1 className="text-page-title text-ink">{sessionsText.heading}</h1>
                <p className="text-body text-ink">{sessionsText.intro}</p>
                <StatusMessage />
                {errors.session !== undefined && <p className="text-body text-danger">{errors.session}</p>}
                {sessions.length === 0 && (
                    <p className="rounded-lg border border-border bg-white p-6 text-body text-ink">
                        {sessionsText.empty}
                    </p>
                )}
                <ul className="space-y-4">
                    {sessions.map((session) => (
                        <li key={session.key} className="space-y-2 rounded-lg border border-border bg-white p-6">
                            {session.current && <StatusBadge tone="success">{sessionsText.thisDevice}</StatusBadge>}
                            <p className="text-body break-words text-ink">{session.device}</p>
                            <p className="text-caption text-ink-muted tabular-nums">{`${sessionsText.lastActive} ${session.lastActive}`}</p>
                            {session.ipAddress !== null && (
                                <p className="text-caption text-ink-muted tabular-nums">{`${sessionsText.ipAddress} ${session.ipAddress}`}</p>
                            )}
                            {!session.current && <EndButton sessionKey={session.key} />}
                        </li>
                    ))}
                </ul>
            </div>
        </AdminLayout>
    );
}
