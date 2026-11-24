import { LegalPlaceholderPage } from '@/components/legal-placeholder-page';
import { pageNames } from '@/content/site';

export default function TermsAndConditions() {
    return <LegalPlaceholderPage title={pageNames.terms} />;
}
