import { Link, router } from '@inertiajs/react';
import { Check, ChevronDown, ListFilter, X } from 'lucide-react';
import { useRef } from 'react';
import { layoutText } from '@/content/ui';

type Option = { label: string; href: string; selected: boolean };

const focus = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald';

// The label says what the options choose between when it is not a status.
export function StatusFilter({ options, label = layoutText.statusFilter }: { options: Option[]; label?: string }) {
    const sheet = useRef<HTMLDialogElement>(null);
    const active = options.find((option) => option.selected);
    const close = () => {
        sheet.current?.close();
    };

    return (
        <div className="@container">
            <button
                type="button"
                aria-haspopup="dialog"
                onClick={() => {
                    sheet.current?.showModal();
                }}
                className={`inline-flex min-h-11 w-full items-center gap-2 rounded-md border border-border bg-white px-4 text-body text-ink @4xl:hidden ${focus}`}
            >
                <ListFilter className="size-5 shrink-0 text-emerald-dark" aria-hidden="true" />
                <span>{label}</span>
                <span className="ml-auto truncate font-semibold">{active?.label}</span>
                <ChevronDown className="size-4 shrink-0" aria-hidden="true" />
            </button>
            <dialog
                ref={sheet}
                aria-label={label}
                onClick={(event) => {
                    if (event.target === event.currentTarget) close();
                }}
                className="mx-auto mt-auto mb-0 max-h-4/5 w-full max-w-lg rounded-t-lg border-0 bg-white p-0 text-ink shadow-md backdrop:bg-ink/50 sm:my-auto sm:rounded-lg"
            >
                <div className="px-4 pb-4">
                    <div className="sticky top-0 flex items-center justify-between border-b border-border bg-white py-2">
                        <h2 className="text-card-heading">{label}</h2>
                        <button
                            type="button"
                            onClick={close}
                            aria-label={layoutText.closeFilters}
                            className={`inline-flex size-11 items-center justify-center rounded-md hover:bg-surface ${focus}`}
                        >
                            <X className="size-5" aria-hidden="true" />
                        </button>
                    </div>
                    <ul className="mt-2 space-y-1">
                        {options.map((option) => (
                            <li key={option.href}>
                                <Link
                                    href={option.href}
                                    onClick={close}
                                    aria-current={option.selected ? 'page' : undefined}
                                    className={`flex min-h-11 items-center justify-between gap-2 rounded-md px-3 py-2 text-body ${focus} ${option.selected ? 'bg-emerald-tint font-semibold text-emerald-dark' : 'hover:bg-surface'}`}
                                >
                                    {option.label}
                                    {option.selected && <Check className="size-5" aria-hidden="true" />}
                                </Link>
                            </li>
                        ))}
                    </ul>
                </div>
            </dialog>
            {options.length > 6 ? (
                <label className="hidden items-center gap-3 text-body @4xl:inline-flex">
                    <ListFilter aria-hidden="true" className="size-5 text-emerald-dark" />
                    {label}
                    <select
                        className={`min-h-11 rounded-md border border-border bg-white px-3 ${focus}`}
                        value={active?.href}
                        onChange={(event) => {
                            router.visit(event.currentTarget.value);
                        }}
                    >
                        {options.map((option) => (
                            <option key={option.href} value={option.href}>
                                {option.label}
                            </option>
                        ))}
                    </select>
                </label>
            ) : (
                <nav aria-label={label} className="hidden flex-wrap gap-2 @4xl:flex">
                    {options.map((option) => (
                        <Link
                            key={option.href}
                            href={option.href}
                            aria-current={option.selected ? 'page' : undefined}
                            className={`inline-flex min-h-11 items-center rounded-md border px-3 text-body ${focus} ${option.selected ? 'border-emerald bg-emerald-tint font-semibold text-emerald-dark' : 'border-border bg-white text-ink hover:border-emerald'}`}
                        >
                            {option.label}
                        </Link>
                    ))}
                </nav>
            )}
        </div>
    );
}
