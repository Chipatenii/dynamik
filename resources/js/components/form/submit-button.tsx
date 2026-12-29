import { LoaderCircle } from 'lucide-react';
import type { ReactNode } from 'react';

type Props = {
    processing: boolean;
    variant?: 'primary' | 'secondary' | 'danger';
    // For an action that is not available yet, such as approving before every file is reviewed.
    disabled?: boolean;
    // The id of the form it sends, when the button sits outside that form.
    form?: string | undefined;
    children: ReactNode;
};

const variants = {
    primary: 'border-emerald bg-emerald text-white enabled:hover:border-emerald-dark enabled:hover:bg-emerald-dark',
    secondary: 'border-emerald bg-white text-emerald enabled:hover:border-emerald-dark enabled:hover:text-emerald-dark',
    danger: 'border-danger bg-white text-danger',
};

// BRAND_UI.md section 5, Buttons: an async button shows a spinner, keeps its width and is
// disabled while working. The label stays readable to screen readers while hidden.
export function SubmitButton({ processing, variant = 'primary', disabled = false, form, children }: Props) {
    return (
        <button
            type="submit"
            form={form}
            disabled={processing || disabled}
            aria-busy={processing}
            className={`relative inline-flex min-h-11 w-full items-center justify-center rounded-md border px-6 py-2 text-body font-semibold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald disabled:cursor-not-allowed disabled:border-border disabled:bg-border disabled:text-ink-muted sm:w-auto ${variants[variant]}`}
        >
            <span className={processing ? 'opacity-0' : undefined}>{children}</span>
            {processing && <LoaderCircle aria-hidden="true" className="absolute size-5 animate-spin" />}
        </button>
    );
}
