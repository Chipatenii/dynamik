type Option = { value: string; label: string };

type Props = {
    id: string;
    name: string;
    label: string;
    value: string;
    options: Option[];
    onChange: (value: string) => void;
    // Shown first with an empty value, so nothing is chosen by accident.
    placeholder?: string | undefined;
    error?: string | undefined;
    helper?: string | undefined;
};

// BRAND_UI.md section 5, Forms: the label above, helper text in muted ink under it, and an
// error in the danger colour under it with the field outlined in danger.
export function SelectField({ id, name, label, value, options, onChange, placeholder, error, helper }: Props) {
    const describedBy =
        [helper === undefined ? null : `${id}-helper`, error === undefined ? null : `${id}-error`]
            .filter((part) => part !== null)
            .join(' ') || undefined;

    return (
        <div className="min-w-0">
            <label htmlFor={id} className="block text-body text-ink">
                {label}
            </label>
            <select
                id={id}
                name={name}
                value={value}
                onChange={(event) => {
                    onChange(event.target.value);
                }}
                aria-invalid={error !== undefined}
                aria-describedby={describedBy}
                className={`mt-2 block h-11 w-full min-w-0 rounded-sm border bg-white px-3 text-body text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald ${
                    error === undefined ? 'border-border' : 'border-danger'
                }`}
            >
                {placeholder !== undefined && <option value="">{placeholder}</option>}
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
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
