import { type ReactNode, useEffect, useId, useRef, useState } from 'react';
import { confirmText } from '@/content/ui';

export type Confirmation = {
    // Completes "You are about to ...", for example "approve the advance".
    action: string;
    heading?: string;
    details?: ReactNode;
    // The person or company the step applies to, if any.
    name?: string;
    // The step can never be reversed, such as a rejection or a recorded payout.
    final?: boolean;
    // The step's own button label, for example "Approve advance" (BRAND_UI.md section 4).
    button: string;
    variant?: 'primary' | 'danger';
};

type Pending = { confirmation: Confirmation; proceed: () => void };

const focusRing = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald';
const base = `action-button inline-flex min-h-12 w-full items-center justify-center rounded-md border px-6 py-2 text-body font-semibold sm:w-auto ${focusRing}`;
const variants = {
    primary: 'border-emerald bg-emerald text-white hover:border-emerald-dark hover:bg-emerald-dark',
    danger: 'border-danger bg-white text-danger',
};
const backButton = 'border-emerald bg-white text-emerald hover:border-emerald-dark hover:text-emerald-dark';

function sentence(confirmation: Confirmation): string {
    const template = confirmation.name === undefined ? confirmText.bodyNoName : confirmText.body;

    return template.replace('{action}', confirmation.action).replace('{name}', confirmation.name ?? '');
}

/**
 * An "Are you sure?" step before a decision (PHASES.md P1-R2). A form calls ask() instead of
 * posting, and the step only runs once the person confirms. Escape, the backdrop and "Go back"
 * all cancel, and the browser returns focus to the button that opened the dialog. "Go back" gets
 * focus when the dialog opens, so a stray Enter never confirms.
 */
export function useConfirm(): { ask: (confirmation: Confirmation, proceed: () => void) => void; dialog: ReactNode } {
    const id = useId();
    const ref = useRef<HTMLDialogElement>(null);
    const back = useRef<HTMLButtonElement>(null);
    const [pending, setPending] = useState<Pending | null>(null);

    useEffect(() => {
        if (pending === null || ref.current === null || ref.current.open) return;
        ref.current.showModal();
        back.current?.focus({ preventScroll: true });
    }, [pending]);

    function close() {
        ref.current?.close();
    }

    const dialog =
        pending === null ? null : (
            <dialog
                ref={ref}
                aria-labelledby={`${id}-heading`}
                aria-describedby={`${id}-text`}
                onClose={() => {
                    setPending(null);
                }}
                onClick={(event) => {
                    if (event.target === event.currentTarget) close();
                }}
                className="m-auto w-full max-w-popover rounded-lg border-0 bg-white p-0 wrap-anywhere text-ink shadow-md backdrop:bg-ink/50 sm:max-w-md"
            >
                <div className="settle space-y-4 p-4 sm:p-6">
                    <h2 id={`${id}-heading`} className="text-card-heading text-ink">
                        {pending.confirmation.heading ?? confirmText.heading}
                    </h2>
                    <div id={`${id}-text`} className="space-y-2 text-body text-ink">
                        <p>{sentence(pending.confirmation)}</p>
                        {pending.confirmation.details}
                        {pending.confirmation.final === true && <p>{confirmText.final}</p>}
                    </div>
                    <div className="flex flex-col gap-3 sm:flex-row sm:flex-wrap">
                        <button
                            type="button"
                            onClick={() => {
                                const { proceed } = pending;
                                close();
                                proceed();
                            }}
                            className={`${base} ${variants[pending.confirmation.variant ?? 'primary']}`}
                        >
                            {pending.confirmation.button}
                        </button>
                        <button ref={back} type="button" onClick={close} className={`${base} ${backButton}`}>
                            {confirmText.back}
                        </button>
                    </div>
                </div>
            </dialog>
        );

    return {
        ask: (confirmation, proceed) => {
            setPending({ confirmation, proceed });
        },
        dialog,
    };
}
