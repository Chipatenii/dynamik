import { router, usePage } from '@inertiajs/react';
import { useEffect, useId, useRef, useState } from 'react';
import { SubmitButton } from '@/components/form/submit-button';
import { idleText } from '@/content/ui';
import { activityKey, idlePlan, latestActivity, signedOutKey } from '@/lib/idle-timer';

// Storage can be blocked, for example in some private windows. The warning still works in
// one tab without it.
function read(storage: () => Storage, key: string): string | null {
    try {
        return storage().getItem(key);
    } catch {
        return null;
    }
}

function write(storage: () => Storage, key: string, value: string | null): void {
    try {
        if (value === null) storage().removeItem(key);
        else storage().setItem(key, value);
    } catch {
        // See read().
    }
}

const local = () => window.localStorage;
const tab = () => window.sessionStorage;

/**
 * Warns a signed-in portal user before the portal signs them out for inactivity, and
 * reloads at the limit so the server does it (SECURITY.md item 2, PHASES.md P1-R3). Any
 * Inertia request in any open tab of the same portal counts as activity, as it does on the
 * server. The server decides: if the page's timer is wrong, the server still signs out.
 */
export function IdleWarning({ logoutRoute }: { logoutRoute: string }) {
    const { idle } = usePage().props;
    const id = useId();
    const dialog = useRef<HTMLDialogElement>(null);
    // Set when the page mounts and on every request after that.
    const lastRequest = useRef(0);
    const [warning, setWarning] = useState(false);
    const [working, setWorking] = useState<'stay' | 'leave' | null>(null);

    useEffect(() => {
        if (idle === null) return;
        const { portal, seconds, warningSeconds } = idle;
        const key = activityKey(portal);
        let timer: number | undefined;

        function schedule() {
            window.clearTimeout(timer);
            const now = Date.now();
            const plan = idlePlan(
                latestActivity(lastRequest.current, read(local, key), now),
                now,
                seconds,
                warningSeconds,
            );

            if (plan.phase === 'active') {
                setWarning(false);
                timer = window.setTimeout(schedule, plan.warnIn);
            } else if (plan.phase === 'warning') {
                setWarning(true);
                timer = window.setTimeout(schedule, plan.signOutIn);
            } else {
                // The limit has passed. The reload lets the server sign the person out and
                // send them to the login page, which reads this note to say why.
                write(tab, signedOutKey, String(Math.round(seconds / 60)));
                router.reload();
            }
        }

        function touch() {
            lastRequest.current = Date.now();
            write(local, key, String(lastRequest.current));
            schedule();
        }

        function otherTab(event: StorageEvent) {
            if (event.key === key) schedule();
        }

        // Every response that still shows this portal signed in was activity on the server.
        // It also means any reload at the limit found the person signed in, so the login
        // page must not later say they were signed out for inactivity. A response that is
        // the login page keeps the note for it.
        function served(signedIn: boolean) {
            if (!signedIn) return;
            write(tab, signedOutKey, null);
            touch();
        }

        served(true);
        const stopListening = router.on('success', (event) => {
            served(event.detail.page.props.idle?.portal === portal);
        });
        window.addEventListener('storage', otherTab);

        return () => {
            window.clearTimeout(timer);
            stopListening();
            window.removeEventListener('storage', otherTab);
        };
    }, [idle]);

    useEffect(() => {
        const element = dialog.current;
        if (element === null) return;

        if (warning && !element.open) {
            element.showModal();
            // "Stay signed in" is the safe choice, so it has focus first.
            element.querySelector<HTMLButtonElement>('button')?.focus();
        } else if (!warning && element.open) {
            element.close();
        }
    }, [warning]);

    if (idle === null) return null;

    function stay() {
        setWorking('stay');
        // Any request counts as activity on the server.
        router.reload({
            onFinish: () => {
                setWorking(null);
            },
        });
    }

    return (
        <dialog
            ref={dialog}
            role="alertdialog"
            aria-labelledby={`${id}-heading`}
            aria-describedby={`${id}-text`}
            // Escape means the person is here, so it keeps them signed in.
            onCancel={(event) => {
                event.preventDefault();
                if (working === null) stay();
            }}
            className="m-auto w-full max-w-popover rounded-lg border-0 bg-white p-0 text-ink shadow-md backdrop:bg-ink/50 sm:max-w-md"
        >
            <div className="space-y-4 p-4 sm:p-6">
                <h2 id={`${id}-heading`} className="text-card-heading text-ink">
                    {idleText.heading}
                </h2>
                <p id={`${id}-text`} className="text-body text-ink">
                    {idleText.body.replace('{minutes}', String(Math.round(idle.warningSeconds / 60)))}
                </p>
                <div className="flex flex-col gap-3 sm:flex-row sm:flex-wrap">
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            stay();
                        }}
                    >
                        <SubmitButton processing={working === 'stay'} disabled={working !== null}>
                            {idleText.stay}
                        </SubmitButton>
                    </form>
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            setWorking('leave');
                            router.post(route(logoutRoute));
                        }}
                    >
                        <SubmitButton processing={working === 'leave'} disabled={working !== null} variant="secondary">
                            {idleText.signOut}
                        </SubmitButton>
                    </form>
                </div>
            </div>
        </dialog>
    );
}
