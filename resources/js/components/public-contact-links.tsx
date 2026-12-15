import { ArrowUpRight, Mail, Phone } from 'lucide-react';
import { emailHref, telephoneHref } from '@/lib/links';

type Props = {
    phones: string[];
    email: string;
};

export function PublicContactLinks({ phones, email }: Props) {
    const links = [
        ...phones.map((phone) => ({ text: phone, href: telephoneHref(phone), icon: Phone })),
        { text: email, href: emailHref(email), icon: Mail },
    ];
    return (
        <div className="divide-y divide-border">
            {links.map((link) => (
                <a
                    key={link.href}
                    href={link.href}
                    className="group flex min-h-11 w-full items-center gap-3 py-3 text-body font-semibold text-emerald-dark tabular-nums underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald"
                >
                    <span className="flex size-11 shrink-0 items-center justify-center rounded-md bg-emerald-tint group-hover:bg-sky-tint motion-safe:transition-colors">
                        <link.icon aria-hidden="true" className="size-5" />
                    </span>
                    <span className="wrap-anywhere">{link.text}</span>
                    <ArrowUpRight
                        aria-hidden="true"
                        className="ml-auto size-5 shrink-0 motion-safe:transition-transform motion-safe:group-hover:translate-x-0.5 motion-safe:group-hover:-translate-y-0.5"
                    />
                </a>
            ))}
        </div>
    );
}
