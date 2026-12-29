import { usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { codeWaitText } from '@/content/ui';

function message(tooMany: boolean, seconds: number): string {
    const count = tooMany ? Math.ceil(seconds / 60) : seconds;
    const text = tooMany
        ? codeWaitText[count === 1 ? 'minute' : 'minutes']
        : codeWaitText[count === 1 ? 'second' : 'seconds'];

    return text.replace('{count}', String(count));
}

// Counts down the wait before a new code. The server still decides when one can be sent.
export function useCodeWait() {
    const { codeWait } = usePage().props;
    const [current, setCurrent] = useState(codeWait);
    const [seconds, setSeconds] = useState(codeWait?.seconds ?? 0);

    // Every answer from the server starts again from its own wait.
    if (current !== codeWait) {
        setCurrent(codeWait);
        setSeconds(codeWait?.seconds ?? 0);
    }

    useEffect(() => {
        if (codeWait === null) return;

        // Measured against the clock, as a phone slows timers down in the background.
        const end = Date.now() + codeWait.seconds * 1000;
        const timer = setInterval(() => {
            const left = Math.max(0, Math.ceil((end - Date.now()) / 1000));
            setSeconds(left);
            if (left === 0) clearInterval(timer);
        }, 1000);

        return () => {
            clearInterval(timer);
        };
    }, [codeWait]);

    // The wait message with the time left, or nothing once it is over. Other errors stay as they are.
    function live(error: string | undefined): string | undefined {
        if (codeWait === null || error !== message(codeWait.tooMany, codeWait.seconds)) return error;

        return seconds === 0 ? undefined : message(codeWait.tooMany, seconds);
    }

    return { waiting: codeWait !== null && seconds > 0, live };
}
