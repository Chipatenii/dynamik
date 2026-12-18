// Timing for the idle warning (SECURITY.md item 2, PHASES.md P1-R3). The server signs a
// portal's user out after its idle limit; this only decides when the page warns and when it
// reloads so the server can do that. Times are in milliseconds unless named in seconds.

export type IdlePortal = 'staff' | 'employer' | 'borrower';

export type IdlePlan =
    { phase: 'active'; warnIn: number } | { phase: 'warning'; signOutIn: number } | { phase: 'expired' };

// Open tabs of one portal share the time of their last request here, so a busy tab stops
// the others from warning.
export function activityKey(portal: IdlePortal): string {
    return `dynamik.activity.${portal}`;
}

// Set just before a tab reloads at the limit, so the login page can say why. Holds the
// limit in minutes.
export const signedOutKey = 'dynamik.signed-out';

export function idlePlan(lastActivity: number, now: number, seconds: number, warningSeconds: number): IdlePlan {
    const deadline = lastActivity + seconds * 1000;
    const warnAt = deadline - Math.min(warningSeconds, seconds) * 1000;

    if (now >= deadline) return { phase: 'expired' };
    if (now >= warnAt) return { phase: 'warning', signOutIn: deadline - now };

    return { phase: 'active', warnIn: warnAt - now };
}

// The later of this tab's last request and the one another tab stored. Anything stored
// that is not a time in the past is ignored, so it can never keep a tab from warning.
export function latestActivity(own: number, stored: string | null, now: number): number {
    const other = stored === null ? Number.NaN : Number(stored);

    return Number.isFinite(other) && other > own && other <= now ? other : own;
}

// The minutes a login page names after an idle sign-out, or null if there was none.
export function signedOutMinutes(stored: string | null): number | null {
    const minutes = stored === null ? Number.NaN : Number(stored);

    return Number.isInteger(minutes) && minutes > 0 ? minutes : null;
}
