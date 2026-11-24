<?php

declare(strict_types=1);

namespace App\Http\Requests\Borrower;

use App\Domain\Kyc\Enums\KycDocumentType;
use App\Support\Text;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Validation\Rule;
use LogicException;

final class UploadKycDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The controller checks the borrower may change their own documents (BorrowerPolicy::update).
        return true;
    }

    /**
     * mimetypes reads the file's content, not the name or the type the browser claims
     * (CLAUDE.md section 6, rule 15).
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', Rule::enum(KycDocumentType::class)],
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
            'type.required' => Text::get('kyc.type_required'),
            'type.string' => Text::get('kyc.type_required'),
            'type.enum' => Text::get('kyc.type_required'),
            'file.required' => Text::get('kyc.file_required'),
            'file.file' => Text::get('kyc.file_required'),
            // PHP refuses a file over its own upload limit before Laravel sees it.
            'file.uploaded' => $size,
            'file.max' => $size,
            'file.mimetypes' => Text::get('kyc.file_type'),
        ];
    }

    public function documentType(): KycDocumentType
    {
        return KycDocumentType::from($this->string('type')->toString());
    }

    public function document(): UploadedFile
    {
        $file = $this->file('file');

        if (! $file instanceof UploadedFile) {
            throw new LogicException('Read the file only after it has passed validation.');
        }

        return $file;
    }
}
