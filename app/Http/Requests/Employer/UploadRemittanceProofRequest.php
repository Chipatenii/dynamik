<?php

declare(strict_types=1);

namespace App\Http\Requests\Employer;

use App\Support\Text;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use LogicException;

/**
 * An employer's proof of payment (PHASES.md P2-E3), with the KYC upload limits. The file is
 * checked and re-encoded again when it is stored.
 */
final class UploadRemittanceProofRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The controller's Gate check and the employer scope decide who may send it.
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['proof' => ['required', 'file', 'max:'.Config::integer('kyc.max_file_kilobytes'), 'mimetypes:application/pdf,image/jpeg,image/png']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $size = Text::get('kyc.file_size', ['megabytes' => intdiv(Config::integer('kyc.max_file_kilobytes'), 1024)]);

        return [
            'proof.required' => Text::get('kyc.file_required'),
            'proof.file' => Text::get('kyc.file_required'),
            'proof.uploaded' => $size,
            'proof.max' => $size,
            'proof.mimetypes' => Text::get('kyc.file_type'),
        ];
    }

    public function proof(): UploadedFile
    {
        $file = $this->file('proof');

        return $file instanceof UploadedFile ? $file : throw new LogicException('Validated above.');
    }
}
