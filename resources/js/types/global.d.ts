import type { route as ziggyRoute } from 'ziggy-js';

declare global {
    // Defined at runtime by the @routes Blade directive in resources/views/app.blade.php.
    const route: typeof ziggyRoute;
}

// Props every page receives from HandleInertiaRequests::share().
declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            status: string | null;
            // Set only on staff portal pages.
            staff: { name: string; permissions: string[] } | null;
            // Set only on employer portal pages.
            employerUser: { name: string; employer: string | null; applicant: boolean } | null;
            // Set only on borrower portal pages.
            borrowerUser: { name: string } | null;
        };
    }
}
