import { PageSection } from '@/components/page-section';
import { legalPlaceholder } from '@/content/site';
import PublicLayout from '@/layouts/public-layout';

// Legal text comes from Dynamik and is never written here (CONTENT.md section 10, PHASES.md section 4).
export function LegalPlaceholderPage({ title }: { title: string }) {
    return (
        <PublicLayout title={title}>
            <PageSection>
                <h1 className="text-page-title text-ink">{title}</h1>
                <p className="mt-6 max-w-3xl rounded-md bg-sky-tint p-6 text-body text-ink">{legalPlaceholder}</p>
            </PageSection>
        </PublicLayout>
    );
}
