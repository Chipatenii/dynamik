import { MapPin } from 'lucide-react';
import { PublicContactLinks } from '@/components/public-contact-links';
import { PageIntro } from '@/components/page-intro';
import { company, contact, pageNames } from '@/content/site';
import PublicLayout from '@/layouts/public-layout';

export default function Contact() {
    return (
        <PublicLayout title={pageNames.contact}>
            <PageIntro
                tone="white"
                pageName={pageNames.contact}
                heading={contact.heading}
                image="/images/contact-support.webp"
            >
                <address className="not-italic">
                    <PublicContactLinks phones={company.phones} email={company.email} />
                    <div className="mt-6 flex items-start gap-3">
                        <span className="flex size-11 shrink-0 items-center justify-center rounded-md bg-sky-tint text-ink">
                            <MapPin aria-hidden="true" className="size-5" />
                        </span>
                        <div>
                            <p className="text-body font-bold text-ink">{company.registeredName}</p>
                            <p className="mt-1 text-body text-pretty text-ink-muted">{company.address}</p>
                        </div>
                    </div>
                </address>
            </PageIntro>
        </PublicLayout>
    );
}
