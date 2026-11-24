import { LegalPlaceholderPage } from '@/components/legal-placeholder-page';
import { pageNames } from '@/content/site';

export default function PrivacyNotice() {
    return <LegalPlaceholderPage title={pageNames.privacy} />;
}
