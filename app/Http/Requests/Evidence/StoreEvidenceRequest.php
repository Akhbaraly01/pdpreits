<?php

namespace App\Http\Requests\Evidence;

use App\Models\ResultSubmission;
use Illuminate\Foundation\Http\FormRequest;

class StoreEvidenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $submissionId = $this->input('submission_id');
        if (! $submissionId) {
            return false;
        }

        $submission = ResultSubmission::query()->where('id', $submissionId)->first();
        if (! $submission) {
            return false;
        }

        return $submission->submitted_by === $this->user()->id;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'submission_id' => ['required', 'exists:result_submissions,id'],
            'file' => [
                'required',
                'file',
                'max:10240',
                'mimes:pdf,jpg,jpeg,png,webp',
                'mimetypes:application/pdf,image/jpeg,image/png,image/webp',
            ],
            'captured_at' => ['nullable', 'date'],
            'gps_latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'gps_longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'is_public' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'submission_id.required' => 'Please select a submission.',
            'submission_id.exists' => 'The selected submission does not exist.',
            'file.required' => 'Please select a file to upload.',
            'file.file' => 'The uploaded file is not valid.',
            'file.mimes' => 'Only PDF, JPEG, PNG or WebP files may be uploaded.',
            'file.mimetypes' => 'Only PDF, JPEG, PNG or WebP files may be uploaded.',
            'file.max' => 'The file may not be greater than 10 MB.',
            'gps_latitude.numeric' => 'GPS latitude must be a valid number.',
            'gps_latitude.between' => 'GPS latitude must be between -90 and 90.',
            'gps_longitude.numeric' => 'GPS longitude must be a valid number.',
            'gps_longitude.between' => 'GPS longitude must be between -180 and 180.',
        ];
    }
}
