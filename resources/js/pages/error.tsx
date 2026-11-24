import { ButtonLink } from '@/components/button-link';
import { PageSection } from '@/components/page-section';
import { errorText } from '@/content/errors';
import PublicLayout from '@/layouts/public-layout';

type Status = keyof typeof errorText.pages;

type Props = {
    status: number;
    reference: string | null;
    retryAfterMinutes: number | null;
};

function isKnownStatus(status: number): status is Status {
    return status in errorText.pages;
}

// SECURITY.md item 12: a plain message and a reference, never any technical detail.
export default function ErrorPage({ status, reference, retryAfterMinutes }: Props) {
    const page = errorText.pages[isKnownStatus(status) ? status : 500];
    const minutesEnd = retryAfterMinutes === 1 ? errorText.tooManyEndOne : errorText.tooManyEnd;
    const text =
        status === 429 && retryAfterMinutes !== null
            ? `${errorText.tooManyStart} ${String(retryAfterMinutes)} ${minutesEnd}`
            : page.text;

    return (
        <PublicLayout title={page.heading}>
            <PageSection>
                <h1 className="text-page-title text-ink">{page.heading}</h1>
                <p className="mt-4 max-w-2xl text-body text-ink">{text}</p>
                {reference !== null && (
                    <p className="mt-4 text-caption text-ink-muted">
                        {errorText.reference} <span className="tabular-nums">{reference}</span>
                    </p>
                )}
                <div className="mt-8">
                    <ButtonLink href={route('home')}>{errorText.homeButton}</ButtonLink>
                </div>
            </PageSection>
        </PublicLayout>
    );
}
