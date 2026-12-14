<?php

declare(strict_types=1);

namespace App\Http\Requests\Employer;

use App\Domain\Employers\Enums\EmployerDocumentType;
use App\Support\Text;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Validation\Rule;
use LogicException;

/**
 * One company document (P1-D3), with the same limits as borrower KYC uploads: PDF, JPEG or
 * PNG and at most the configured size (CLAUDE.md section 6, rule 15).
 */
final class UploadEmployerDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(EmployerDocumentType::class)],
            'file' => ['required', 'file', 'max:'.Config::integer('kyc.max_file_kilobytes'), 'mimetypes:application/pdf,image/jpeg,image/png'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $size = Text::get('kyc.file_size', ['megabytes' => intdiv(Config::integer('kyc.max_file_kilobytes'), 1024)]);

        return [
            'type.*' => Text::get('employer.choose_option'),
            'file.required' => Text::get('kyc.file_required'),
            'file.file' => Text::get('kyc.file_required'),
            'file.uploaded' => $size,
            'file.max' => $size,
            'file.mimetypes' => Text::get('kyc.file_type'),
        ];
    }

    public function documentType(): EmployerDocumentType
    {
        return EmployerDocumentType::from($this->string('type')->toString());
    }

    public function document(): UploadedFile
    {
        $file = $this->file('file');

        return $file instanceof UploadedFile ? $file : throw new LogicException('Validated above.');
    }
}
