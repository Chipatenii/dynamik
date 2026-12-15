import { Check, Files, X, type LucideIcon } from 'lucide-react';
import { useId, useRef } from 'react';
import { comparisonText } from '@/content/ui';

type Option = {
    label: string;
    icon: LucideIcon;
    title: string;
    details: { label: string; value: string }[];
    requirementsHeading: string;
    requirements: string[];
};

type Props = {
    label: string;
    options: Option[];
    selected: number;
    onSelect: (index: number) => void;
};

const focusRing = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald';

function Requirements({ option }: { option: Option }) {
    return (
        <ul role="list" className="mt-4 grid gap-3 text-body">
            {option.requirements.map((item) => (
                <li key={item} className="flex items-start gap-3">
                    <Check aria-hidden="true" className="mt-1 size-4 shrink-0 text-emerald-dark" />
                    {item}
                </li>
            ))}
        </ul>
    );
}

function DocumentSheet({ option }: { option: Option }) {
    const dialog = useRef<HTMLDialogElement>(null);
    const id = useId();
    return (
        <div className="mt-4 md:mt-0">
            <button
                type="button"
                aria-haspopup="dialog"
                aria-controls={id}
                onClick={(event) => {
                    event.currentTarget.focus();
                    dialog.current?.showModal();
                }}
                className={`public-action inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-md border border-emerald bg-white px-3 py-2 text-body font-semibold text-emerald-dark md:hidden ${focusRing}`}
            >
                <Files aria-hidden="true" className="size-4 shrink-0" />
                <span>{comparisonText.view}</span>
            </button>
            <dialog
                ref={dialog}
                id={id}
                aria-labelledby={`${id}-title`}
                onClick={(event) => {
                    if (event.target === event.currentTarget) event.currentTarget.close();
                }}
                className="public-dialog m-auto mb-0 max-h-dvh w-full max-w-xl overscroll-contain rounded-t-lg bg-white p-0 text-ink backdrop:bg-ink/50 sm:mb-auto sm:rounded-lg"
            >
                <div className="p-4 sm:p-6">
                    <h3 id={`${id}-title`} className="text-section-heading text-balance">
                        {option.requirementsHeading}
                    </h3>
                    <Requirements option={option} />
                    <button
                        type="button"
                        onClick={() => {
                            dialog.current?.close();
                        }}
                        className={`public-action mt-6 inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-md bg-emerald px-6 py-2 text-body font-semibold text-white hover:bg-emerald-dark ${focusRing}`}
                    >
                        <X aria-hidden="true" className="size-4" />
                        <span>{comparisonText.close}</span>
                    </button>
                </div>
            </dialog>
        </div>
    );
}

// On a phone the panels share the same grid cells. The hidden panel reserves
// the space for the longer description so the next action stays in place.
// On desktop the subgrid aligns each pair of facts across both columns.
export function ProductComparison({ label, options, selected, onSelect }: Props) {
    const id = useId();
    const current = options[selected];
    return (
        <>
            <div
                role="group"
                aria-label={label}
                className="mb-6 grid grid-cols-2 gap-1 rounded-lg bg-surface p-1 md:hidden"
            >
                {options.map((option, index) => (
                    <button
                        key={option.title}
                        type="button"
                        aria-pressed={index === selected}
                        aria-controls={`${id}-${String(index)}`}
                        onClick={() => {
                            onSelect(index);
                        }}
                        className={`public-action flex min-h-11 items-center justify-center rounded-md px-2 py-2 text-body font-semibold text-ink aria-pressed:bg-emerald aria-pressed:text-white ${focusRing}`}
                    >
                        <span>{option.label}</span>
                    </button>
                ))}
            </div>
            <div className="grid md:grid-cols-2 md:gap-y-6 md:divide-x md:divide-border">
                {options.map((option, index) => (
                    <article
                        id={`${id}-${String(index)}`}
                        key={option.title}
                        className={`col-start-1 row-start-1 grid min-w-0 grid-rows-subgrid gap-y-4 md:visible md:col-start-auto md:row-start-1 md:gap-y-6 md:first:pr-8 md:last:pl-8 lg:first:pr-12 lg:last:pl-12 ${option.details.length === 2 ? 'row-span-3 md:row-span-4' : 'row-span-4 md:row-span-5'} ${index === selected ? 'visible' : 'invisible'}`}
                    >
                        <h2 className="flex items-center gap-3 text-section-heading text-balance">
                            <span className="inline-flex size-11 shrink-0 items-center justify-center rounded-md bg-sky-tint text-emerald-dark">
                                <option.icon aria-hidden="true" className="size-5" />
                            </span>
                            {option.title}
                        </h2>
                        <dl
                            key={index === selected ? 'current' : 'alternative'}
                            className={`grid grid-rows-subgrid ${option.details.length === 2 ? 'row-span-2' : 'row-span-3'} ${index === selected ? 'public-reveal' : ''}`}
                        >
                            {option.details.map((detail) => (
                                <div key={detail.label}>
                                    <dt className="text-caption text-ink-muted">{detail.label}</dt>
                                    <dd className="mt-1 text-body text-pretty text-ink">{detail.value}</dd>
                                </div>
                            ))}
                        </dl>
                        <div className="hidden border-t border-border pt-6 md:block">
                            <h3 className="text-body font-bold text-ink">{option.requirementsHeading}</h3>
                            <Requirements option={option} />
                        </div>
                    </article>
                ))}
            </div>
            {current && <DocumentSheet option={current} />}
        </>
    );
}
