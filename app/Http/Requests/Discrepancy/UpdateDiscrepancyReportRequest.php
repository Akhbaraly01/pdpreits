<?php

namespace App\Http\Requests\Discrepancy;

use Illuminate\Foundation\Http\FormRequest;

class UpdateDiscrepancyReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $report = $this->route('report');
        if (! $report) {
            return false;
        }

        $user = $this->user();
        if (! $user) {
            return false;
        }

        return $user->canVerify() || $user->isAdmin();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', 'in:pending,under_review,confirmed,dismissed,partially_confirmed'],
            'review_notes' => ['nullable', 'string', 'max:5000'],
            'resolution' => ['nullable', 'string', 'in:confirmed,dismissed,partially_confirmed'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.required' => 'Please select a status.',
            'status.in' => 'The selected status is invalid.',
            'review_notes.max' => 'The review notes may not be greater than 5000 characters.',
            'resolution.in' => 'The selected resolution is invalid.',
        ];
    }
}
