import { Eye, EyeOff } from 'lucide-react';
import { type HTMLAttributes, useEffect, useRef, useState } from 'react';
import { passwordFieldText } from '@/content/ui';
import { useCodeWait } from '@/lib/use-code-wait';

type Props = {
    id: string;
    name: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
    error?: string | undefined;
    helper?: string | undefined;
    placeholder?: string | undefined;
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
// A password field also gets a button to show or hide what was typed.
export function TextField({
    id,
    name,
    label,
    value,
    onChange,
    error: givenError,
    helper,
    placeholder,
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
    const error = useCodeWait().live(givenError);
    const describedBy =
        [helper === undefined ? null : `${id}-helper`, error === undefined ? null : `${id}-error`]
            .filter((part) => part !== null)
            .join(' ') || undefined;
    const isPassword = type === 'password';
    const input = useRef<HTMLInputElement>(null);
    const [shown, setShown] = useState(false);

    // Hide the password again once the form is sent, so it is never left on screen.
    useEffect(() => {
        const form = input.current?.form;

        if (!isPassword || !form) {
            return;
        }

        const hide = () => {
            setShown(false);
        };

        form.addEventListener('submit', hide);

        return () => {
            form.removeEventListener('submit', hide);
        };
    }, [isPassword]);

    const ToggleIcon = shown ? EyeOff : Eye;
    const padding =
        unit === 'ZMW'
            ? 'pr-3 pl-16 tabular-nums'
            : unit === '%'
              ? 'pr-10 pl-3 tabular-nums'
              : isPassword
                ? 'pr-12 pl-3'
                : 'px-3';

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
                    ref={input}
                    id={id}
                    name={name}
                    type={isPassword && shown ? 'text' : type}
                    value={value}
                    onChange={(event) => {
                        onChange(event.target.value);
                    }}
                    placeholder={placeholder}
                    autoComplete={autoComplete}
                    // A shown password must not go to a browser's online spelling check.
                    spellCheck={isPassword ? false : undefined}
                    autoCapitalize={isPassword ? 'none' : undefined}
                    inputMode={inputMode}
                    maxLength={maxLength}
                    required={required}
                    pattern={pattern}
                    min={min}
                    max={max}
                    aria-invalid={error !== undefined}
                    aria-describedby={describedBy}
                    className={`block h-12 w-full min-w-0 rounded-sm border bg-white ${padding} text-body text-ink placeholder:text-ink-muted placeholder:opacity-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald ${
                        error === undefined ? 'border-border' : 'border-danger'
                    }`}
                />
                {isPassword && (
                    <button
                        type="button"
                        aria-controls={id}
                        aria-label={shown ? passwordFieldText.hide : passwordFieldText.show}
                        onClick={() => {
                            setShown(!shown);
                        }}
                        className="absolute inset-y-0 right-0 flex size-11 items-center justify-center rounded-sm text-ink-muted hover:text-emerald focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald"
                    >
                        <ToggleIcon aria-hidden="true" className="size-5" />
                    </button>
                )}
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
