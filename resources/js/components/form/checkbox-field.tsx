type Props = {
    id: string;
    name: string;
    label: string;
    checked: boolean;
    onChange: (checked: boolean) => void;
    helper: string;
    error?: string | undefined;
};

// A tick with its label beside it and helper text under it, laid out like the other fields
// (BRAND_UI.md section 5, Forms). The label is the 44 px touch target.
export function CheckboxField({ id, name, label, checked, onChange, helper, error }: Props) {
    return (
        <div>
            <label className="flex min-h-11 items-center gap-3 text-body text-ink">
                <input
                    id={id}
                    type="checkbox"
                    name={name}
                    checked={checked}
                    onChange={(event) => {
                        onChange(event.target.checked);
                    }}
                    aria-invalid={error !== undefined}
                    aria-describedby={error === undefined ? `${id}-helper` : `${id}-helper ${id}-error`}
                    className="size-5 shrink-0 accent-emerald focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald"
                />
                {label}
            </label>
            <p id={`${id}-helper`} className="text-caption text-ink-muted">
                {helper}
            </p>
            {error !== undefined && (
                <p id={`${id}-error`} className="mt-2 text-caption text-danger">
                    {error}
                </p>
            )}
        </div>
    );
}
