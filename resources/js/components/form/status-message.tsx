import { CircleCheck } from 'lucide-react';
import { usePage } from '@inertiajs/react';

// One-off confirmations from the server, such as "We sent a new code."
export function StatusMessage() {
    const { status } = usePage().props;

    if (status === null) {
        return null;
    }

    return (
        <p role="status" className="settle flex items-start gap-3 rounded-md bg-emerald-tint p-4 text-body text-ink">
            <CircleCheck aria-hidden="true" className="size-5 shrink-0 text-emerald-dark" />
            {status}
        </p>
    );
}
