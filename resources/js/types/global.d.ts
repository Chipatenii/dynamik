import type { route as ziggyRoute } from 'ziggy-js';
import type { IdlePortal } from '@/lib/idle-timer';

declare global {
    // Defined at runtime by the @routes Blade directive in resources/views/app.blade.php.
    const route: typeof ziggyRoute;
}

// Props every page receives from HandleInertiaRequests::share().
declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            status: string | null;
            // Set when a new code was asked for too soon or too often.
            codeWait: { seconds: number; tooMany: boolean } | null;
            // Set only on staff portal pages.
            staff: { name: string; permissions: string[] } | null;
            // Set only on employer portal pages.
            employerUser: { name: string; employer: string | null; applicant: boolean } | null;
            // Set only on borrower portal pages.
            borrowerUser: { name: string } | null;
            // Set on a portal's pages while its user is signed in (SECURITY.md item 2).
            idle: { portal: IdlePortal; seconds: number; warningSeconds: number } | null;
        };
    }
}
