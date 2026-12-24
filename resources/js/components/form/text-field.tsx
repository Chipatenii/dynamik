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
    unit?: '%' | 'ZMW' | undefined;
    required?: boolean;
    pattern?: string | undefined;
    min?: string | undefined;
    max?: string | undefined;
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
    unit,
    required,
    pattern,
    min,
    max,
}: Props) {
    const describedBy =
        [helper === undefined ? null : `${id}-helper`, error === undefined ? null : `${id}-error`]
            .filter((part) => part !== null)
            .join(' ') || undefined;

    return (
        <div className="min-w-0">
            <label htmlFor={id} className="block text-body text-ink">
                {label}
                {unit && <span className="sr-only"> ({unit})</span>}
            </label>
            <div className="relative mt-2">
                {unit && (
                    <span
                        aria-hidden="true"
                        className={`pointer-events-none absolute inset-y-0 flex items-center text-body text-ink-muted ${unit === 'ZMW' ? 'left-3' : 'right-3'}`}
                    >
                        {unit}
                    </span>
                )}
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
                    required={required}
                    pattern={pattern}
                    min={min}
                    max={max}
                    aria-invalid={error !== undefined}
                    aria-describedby={describedBy}
                    className={`block h-11 w-full min-w-0 rounded-sm border bg-white ${unit === 'ZMW' ? 'pr-3 pl-16 tabular-nums' : unit === '%' ? 'pr-10 pl-3 tabular-nums' : 'px-3'} text-body text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald ${
                        error === undefined ? 'border-border' : 'border-danger'
                    }`}
                />
            </div>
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
