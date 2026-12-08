<?php

namespace App\Http\Requests\Party;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePartyRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255', Rule::unique('parties')->ignore($this->route('party')->id)],
            'acronym' => ['required', 'string', 'max:16', Rule::unique('parties')->ignore($this->route('party')->id)],
            'color' => ['nullable', 'string', 'max:9'],
            'founded_year' => ['nullable', 'integer', 'min:1900', 'max:2027'],
            'ideology' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'The party name is required.',
            'name.unique' => 'The party name is already taken.',
            'acronym.required' => 'The party acronym is required.',
            'acronym.unique' => 'The party acronym is already taken.',
            'acronym.max' => 'The party acronym may not be greater than 16 characters.',
        ];
    }
}
