import { CheckboxField } from '@/components/form/checkbox-field';
import { employersText } from '@/content/admin';

const ticks = ['payslips_required', 'bank_statements_required', 'pre_approval_form_required'] as const;

export type DocumentTick = (typeof ticks)[number];

type Props = {
    checked: Record<DocumentTick, boolean>;
    onChange: (tick: DocumentTick, checked: boolean) => void;
    errors: Partial<Record<DocumentTick, string>>;
};

// What an employer's staff upload with each application (SYSTEM_DESIGN.md section 6.8), on
// both forms where Dynamik sets up an employer. One message covers all three ticks.
export function DocumentTicks({ checked, onChange, errors }: Props) {
    const error = ticks.map((tick) => errors[tick]).find((message) => message !== undefined);

    return (
        <fieldset aria-describedby={`documents-intro${error === undefined ? '' : ' documents-error'}`}>
            <legend className="text-body font-semibold text-ink">{employersText.documentsHeading}</legend>
            <p id="documents-intro" className="mt-2 text-body text-ink-muted">
                {employersText.documentsIntro}
            </p>
            <div className="mt-4 space-y-4">
                {ticks.map((tick) => (
                    <CheckboxField
                        key={tick}
                        id={tick}
                        name={tick}
                        label={employersText.documents[tick].label}
                        checked={checked[tick]}
                        onChange={(value) => {
                            onChange(tick, value);
                        }}
                        helper={employersText.documents[tick].helper}
                    />
                ))}
            </div>
            {error !== undefined && (
                <p id="documents-error" className="mt-2 text-caption text-danger">
                    {error}
                </p>
            )}
        </fieldset>
    );
}
