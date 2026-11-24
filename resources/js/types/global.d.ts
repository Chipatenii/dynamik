import type { route as ziggyRoute } from 'ziggy-js';

declare global {
    // Defined at runtime by the @routes Blade directive in resources/views/app.blade.php.
    const route: typeof ziggyRoute;
}
