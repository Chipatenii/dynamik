import { useEffect, useState } from 'react';
import { idleText } from '@/content/ui';
import { signedOutKey, signedOutMinutes } from '@/lib/idle-timer';

function storedMinutes(): number | null {
    try {
        return signedOutMinutes(window.sessionStorage.getItem(signedOutKey));
    } catch {
        // Storage can be blocked. The login page then shows no note.
        return null;
    }
}

// After the portal signs someone out for inactivity, the login page says why, once
// (PHASES.md P1-R3). IdleWarning leaves the note in this tab just before it reloads.
export function SignedOutNote() {
    const [minutes] = useState(storedMinutes);

    useEffect(() => {
        try {
            window.sessionStorage.removeItem(signedOutKey);
        } catch {
            // See storedMinutes().
        }
    }, []);

    if (minutes === null) return null;

    return (
        <p role="status" className="rounded-md bg-sky-tint p-4 text-body text-ink">
            {idleText.signedOut.replace('{minutes}', String(minutes))}
        </p>
    );
}
