<?php

namespace App\Http\Requests\Discrepancy;

use Illuminate\Foundation\Http\FormRequest;

class StoreDiscrepancyReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Any authenticated or unauthenticated user can report
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'election_id' => ['required', 'exists:elections,id'],
            'polling_unit_id' => ['required', 'exists:polling_units,id'],
            'description' => ['required', 'string', 'min:10', 'max:5000'],
            'agent_reported_votes' => ['nullable', 'array'],
            'agent_reported_votes.*' => ['nullable', 'integer', 'min:0'],
            'inec_reported_votes' => ['nullable', 'array'],
            'inec_reported_votes.*' => ['nullable', 'integer', 'min:0'],
            'evidence_files' => ['nullable', 'array'],
            'evidence_files.*' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'election_id.required' => 'Please select an election.',
            'election_id.exists' => 'The selected election does not exist.',
            'polling_unit_id.required' => 'Please select a polling unit.',
            'polling_unit_id.exists' => 'The selected polling unit does not exist.',
            'description.required' => 'Please describe the discrepancy.',
            'description.min' => 'The description must be at least 10 characters.',
            'description.max' => 'The description may not be greater than 5000 characters.',
        ];
    }
}
