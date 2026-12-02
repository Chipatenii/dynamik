import { Link } from '@inertiajs/react';
import { LogoLockup } from '@/components/logo-lockup';
import { company } from '@/content/site';

const focusRing = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald';

// BRAND_UI.md section 1: the primary lockup on white, at its 180 px minimum width with clear
// space around it. The same as the public header. See LogoLockup for why it is built in for now.
export function BrandLogo({ href }: { href?: string }) {
    const image = <LogoLockup title={company.registeredName} />;

    if (href === undefined) {
        return <div className="inline-flex shrink-0 py-4">{image}</div>;
    }

    return (
        <Link href={href} className={`inline-flex shrink-0 rounded-sm py-4 ${focusRing}`}>
            {image}
        </Link>
    );
}
