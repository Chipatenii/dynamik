import { Download } from 'lucide-react';

export type DocumentLink<Type extends string> = {
    id: number;
    type: Type;
    // Only when the application has more than one file of this type.
    number: number | null;
    url: string;
};

type Props<Type extends string> = {
    documents: DocumentLink<Type>[];
    labels: Record<Type, string>;
};

// The files uploaded with an application (SYSTEM_DESIGN.md section 6.8), as the staff and the
// employer see them. The server lists only the files the person may open.
export function DocumentLinks<Type extends string>({ documents, labels }: Props<Type>) {
    return (
        <ul className="flex flex-wrap gap-x-6">
            {documents.map((document) => (
                <li key={document.id}>
                    {/* A plain link, so the browser downloads the file. The signed address expires after a few minutes. */}
                    <a
                        href={document.url}
                        className="inline-flex min-h-11 items-center gap-2 text-body text-emerald-dark underline underline-offset-4 hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald"
                    >
                        <Download aria-hidden="true" className="size-4 shrink-0" />
                        {document.number === null
                            ? labels[document.type]
                            : `${labels[document.type]} ${String(document.number)}`}
                    </a>
                </li>
            ))}
        </ul>
    );
}
