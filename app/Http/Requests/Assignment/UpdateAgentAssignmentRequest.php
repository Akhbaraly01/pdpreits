<?php

namespace App\Http\Requests\Assignment;

use App\Http\Requests\Assignment\Concerns\AuthorizesAgentAssignments;
use Illuminate\Foundation\Http\FormRequest;

class UpdateAgentAssignmentRequest extends FormRequest
{
    use AuthorizesAgentAssignments;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', 'in:active,inactive,completed,suspended'],
            'notes' => ['nullable', 'string', 'max:5000'],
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
            'notes.max' => 'The notes may not be greater than 5000 characters.',
        ];
    }
}
