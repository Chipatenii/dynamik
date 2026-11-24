import { usePage } from '@inertiajs/react';

// One-off confirmations from the server, such as "We sent a new code."
export function StatusMessage() {
    const { status } = usePage().props;

    if (status === null) {
        return null;
    }

    return (
        <p role="status" className="rounded-md bg-emerald-tint p-4 text-body text-ink">
            {status}
        </p>
    );
}
