import type { HTMLAttributes } from 'react';

type Props = {
    id: string;
    name: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
    error?: string | undefined;
    helper?: string | undefined;
    type?: 'text' | 'tel' | 'password' | 'email' | 'date';
    autoComplete?: string;
    inputMode?: HTMLAttributes<HTMLInputElement>['inputMode'];
    maxLength?: number;
};

// BRAND_UI.md section 5, Forms: the label sits above the input, helper text in muted ink
// under it, and an error in the danger colour under it with the field outlined in danger.
export function TextField({
    id,
    name,
    label,
    value,
    onChange,
    error,
    helper,
    type = 'text',
    autoComplete,
    inputMode,
    maxLength,
}: Props) {
    const describedBy =
        [helper === undefined ? null : `${id}-helper`, error === undefined ? null : `${id}-error`]
            .filter((part) => part !== null)
            .join(' ') || undefined;

    return (
        <div>
            <label htmlFor={id} className="block text-body text-ink">
                {label}
            </label>
            <input
                id={id}
                name={name}
                type={type}
                value={value}
                onChange={(event) => {
                    onChange(event.target.value);
                }}
                autoComplete={autoComplete}
                inputMode={inputMode}
                maxLength={maxLength}
                aria-invalid={error !== undefined}
                aria-describedby={describedBy}
                className={`mt-2 block h-11 w-full rounded-sm border bg-white px-3 text-body text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald ${
                    error === undefined ? 'border-border' : 'border-danger'
                }`}
            />
            {helper !== undefined && (
                <p id={`${id}-helper`} className="mt-2 text-caption text-ink-muted">
                    {helper}
                </p>
            )}
            {error !== undefined && (
                <p id={`${id}-error`} className="mt-2 text-caption text-danger">
                    {error}
                </p>
            )}
        </div>
    );
}
