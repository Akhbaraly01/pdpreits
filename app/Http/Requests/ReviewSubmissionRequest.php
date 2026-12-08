<?php

namespace App\Http\Requests;

use App\Models\ResultSubmission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReviewSubmissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $submission = $this->route('submission');

        return $submission instanceof ResultSubmission
            && $this->user()?->can('review', $submission) === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'decision' => ['required', 'string', Rule::in(['verified', 'rejected'])],
            'notes' => [
                'nullable',
                'string',
                'max:2000',
                Rule::requiredIf(fn () => $this->input('decision') === 'rejected'),
                'min:5',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'notes.required' => 'A reason is required when rejecting a submission.',
            'notes.min' => 'The reason must be at least 5 characters.',
        ];
    }
}
