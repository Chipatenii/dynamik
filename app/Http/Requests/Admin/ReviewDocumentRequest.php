<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Domain\Kyc\Enums\DocumentReviewStatus;
use App\Support\Text;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ReviewDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route needs the review kyc permission, checked again in the controller.
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'decision' => ['required', 'string', Rule::in([DocumentReviewStatus::Accepted->value, DocumentReviewStatus::Rejected->value])],
            'reason' => ['nullable', 'required_if:decision,rejected', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'decision.required' => Text::get('admin.decision_required'),
            'decision.in' => Text::get('admin.decision_required'),
            'reason.required_if' => Text::get('admin.reason_required'),
            'reason.max' => Text::get('admin.reason_too_long'),
        ];
    }

    public function decision(): DocumentReviewStatus
    {
        return DocumentReviewStatus::from($this->string('decision')->toString());
    }

    public function reason(): ?string
    {
        $reason = trim($this->string('reason')->toString());

        return $reason === '' ? null : $reason;
    }
}
