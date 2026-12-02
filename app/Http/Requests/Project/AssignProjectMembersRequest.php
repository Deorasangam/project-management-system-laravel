<?php

namespace App\Http\Requests\Project;

use Illuminate\Foundation\Http\FormRequest;

class AssignProjectMembersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('user_id') && ! $this->has('user_ids')) {
            $this->merge([
                'user_ids' => [$this->input('user_id')],
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'user_ids' => ['required', 'array', 'min:1'],
            'user_ids.*' => ['required', 'integer', 'distinct', 'exists:users,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'user_ids.required' => 'Please provide at least one developer ID to assign.',
            'user_ids.*.exists' => 'One or more selected users do not exist.',
            'user_ids.*.distinct' => 'Duplicate user IDs are not allowed in the same request.',
        ];
    }
}
