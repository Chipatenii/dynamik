type Props = {
    id: string;
    name: string;
    label: string;
    onChange: (file: File | null) => void;
    error?: string | undefined;
    helper?: string | undefined;
};

// One PDF, JPEG or PNG file in a form, laid out like TextField (BRAND_UI.md section 5,
// Forms). The server checks the type, size and contents again. To empty the input after
// an upload, give the field a new key.
export function FileField({ id, name, label, onChange, error, helper }: Props) {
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
                type="file"
                accept="application/pdf,image/jpeg,image/png"
                onChange={(event) => {
                    onChange(event.target.files?.[0] ?? null);
                }}
                aria-invalid={error !== undefined}
                aria-describedby={describedBy}
                className={`mt-2 block w-full rounded-sm border bg-white p-2 text-body text-ink file:mr-4 file:min-h-10 file:rounded-sm file:border-0 file:bg-emerald-tint file:px-4 file:text-body file:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald ${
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
