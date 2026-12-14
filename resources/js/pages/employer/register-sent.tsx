import { AuthCard } from '@/components/auth-card';
import { ButtonLink } from '@/components/button-link';
import { applicantSentText } from '@/content/employer-application';
import PublicLayout from '@/layouts/public-layout';

// After the mobile number is confirmed, the password link goes to the applicant's email,
// which also confirms the address (PHASES.md P1-D1).
export default function EmployerRegisterSent() {
    return (
        <PublicLayout title={applicantSentText.heading}>
            <AuthCard heading={applicantSentText.heading}>
                <p className="text-body text-ink">{applicantSentText.text}</p>
                <p className="text-body text-ink-muted">{applicantSentText.noEmail}</p>
                <ButtonLink href={route('employer.password.request')} variant="secondary">
                    {applicantSentText.newLinkButton}
                </ButtonLink>
            </AuthCard>
        </PublicLayout>
    );
}
