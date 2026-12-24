<?php

declare(strict_types=1);

namespace App\Http\Requests\Borrower;

use App\Http\Requests\Borrower\Concerns\AdvanceTerms;
use App\Support\Text;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use LogicException;

/**
 * An application for an advance (PHASES.md P2-04 and P2-18). The files are checked by
 * content and re-encoded again when they are stored (CLAUDE.md section 6, rule 15).
 */
final class ApplyForAdvanceRequest extends FormRequest
{
    use AdvanceTerms;

    public function authorize(): bool
    {
        // The controller checks the borrower's policy.
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $file = ['required', 'file', 'max:'.Config::integer('kyc.max_file_kilobytes'), 'mimetypes:application/pdf,image/jpeg,image/png'];

        return [
            ...$this->termsRules(),
            'application_key' => ['required', 'uuid'],
            'payslip' => $file,
            // Ignored when the employer does not ask for it (SYSTEM_DESIGN.md section 6.8).
            'pre_approval_form' => $this->needsPreApprovalForm() ? $file : ['exclude'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $size = Text::get('kyc.file_size', ['megabytes' => intdiv(Config::integer('kyc.max_file_kilobytes'), 1024)]);
        $messages = [...$this->termsMessages(), 'application_key.*' => Text::get('borrower.apply_reload')];

        foreach (['payslip', 'pre_approval_form'] as $field) {
            $messages["{$field}.required"] = Text::get("borrower.apply_{$field}_required");
            $messages["{$field}.file"] = Text::get("borrower.apply_{$field}_required");
            // PHP refuses a file over its own upload limit before Laravel sees it.
            $messages["{$field}.uploaded"] = $size;
            $messages["{$field}.max"] = $size;
            $messages["{$field}.mimetypes"] = Text::get('kyc.file_type');
        }

        return $messages;
    }

    public function applicationKey(): string
    {
        return strtolower($this->string('application_key')->toString());
    }

    public function payslip(): UploadedFile
    {
        return $this->upload('payslip') ?? throw new LogicException('Read the file only after it has passed validation.');
    }

    public function preApprovalForm(): ?UploadedFile
    {
        return $this->needsPreApprovalForm() ? $this->upload('pre_approval_form') : null;
    }

    private function needsPreApprovalForm(): bool
    {
        return $this->employer()?->pre_approval_form_required === true;
    }

    private function upload(string $field): ?UploadedFile
    {
        $file = $this->file($field);

        return $file instanceof UploadedFile ? $file : null;
    }
}
