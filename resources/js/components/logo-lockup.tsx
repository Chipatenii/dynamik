// Temporary (Innocent, 2 December 2026): the primary lockup built into the page, so its
// lettering uses the site's own Open Sans. The SVG master in public/brand stores the lettering
// as live text, and browsers draw an image's text in a substitute font, which cut off the
// last letters. The shapes, positions and sizes are copied unchanged from
// dynamik-logo-primary.svg. Once the master is re-exported with outlined text, switch back to
// the file and delete this component (tests/Unit/BrandAssetsTest.php flags it).
export function LogoLockup({ title }: { title: string }) {
    return (
        <svg
            viewBox="0 0 922.6 270.26"
            role="img"
            aria-label={title}
            width={180}
            height={53}
            className="block h-auto w-[180px]"
        >
            <path
                className="fill-sky"
                d="M229.95,0H6.25C2.8,0,0,2.8.01,6.25l.4,178.07c0,1.57,1.95,2.28,2.96,1.08,18.44-22.1,44.53-48.81,79.82-73.88,28.03-19.9,54.79-33.75,77.22-43.43,14.45-6.29,31.26-12.59,50.28-17.99,21.11-6,40.55-9.63,57.51-11.84,0-21.13-17.13-38.26-38.26-38.26Z"
            />
            <path
                className="fill-emerald"
                d="M0,229.88v33.84c0,3.61,2.93,6.54,6.54,6.54h188.79c40.25,0,72.88-32.63,72.88-72.88v-113.48c0-4.03-3.59-7.1-7.57-6.46-34.29,5.47-85.02,17.91-139.58,48.43C62.37,158.7,23.72,198.75,1.5,225.7c-.97,1.18-1.5,2.65-1.5,4.17Z"
            />
            <text
                transform="translate(297.93 137.82)"
                fontSize={130}
                fontWeight={700}
                className="fill-emerald font-sans"
            >
                DYNAMIK
            </text>
            <text
                transform="translate(306.54 198.86)"
                fontSize={67.59}
                fontWeight={400}
                className="fill-emerald font-sans"
            >
                CREDIT SOLUTIONS
            </text>
        </svg>
    );
}
