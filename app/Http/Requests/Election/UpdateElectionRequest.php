<?php

namespace App\Http\Requests\Election;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateElectionRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:120', Rule::unique('elections')->ignore($this->route('election')->id)],
            'type' => ['required', 'string', 'in:presidential,governorship,senatorial,house_of_representatives,state_assembly,local_government'],
            'election_date' => ['required', 'date'],
            'status' => ['required', 'string', 'in:upcoming,live,collation,declared,archived'],
            'description' => ['nullable', 'string', 'max:5000'],
            'is_demo' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'The election name is required.',
            'slug.required' => 'The election slug is required.',
            'slug.unique' => 'The election slug is already taken.',
            'type.required' => 'The election type is required.',
            'election_date.required' => 'The election date is required.',
            'status.required' => 'The election status is required.',
        ];
    }
}
