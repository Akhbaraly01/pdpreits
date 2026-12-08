<?php

namespace App\Http\Requests\Assignment;

use Illuminate\Foundation\Http\FormRequest;

class StoreAgentAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canManageUsers() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'exists:users,id'],
            'election_id' => ['required', 'exists:elections,id'],
            'state_id' => ['nullable', 'exists:states,id'],
            'lga_id' => ['nullable', 'exists:lgas,id'],
            'ward_id' => ['nullable', 'exists:wards,id'],
            'polling_unit_id' => ['nullable', 'exists:polling_units,id'],
            'assignment_type' => ['required', 'string', 'in:polling_unit,ward,lga,state'],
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
            'user_id.required' => 'Please select an agent.',
            'user_id.exists' => 'The selected user does not exist.',
            'election_id.required' => 'Please select an election.',
            'election_id.exists' => 'The selected election does not exist.',
            'assignment_type.required' => 'Please select an assignment type.',
            'assignment_type.in' => 'The selected assignment type is invalid.',
            'status.required' => 'Please select a status.',
            'status.in' => 'The selected status is invalid.',
        ];
    }
}
