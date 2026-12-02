<?php

namespace App\Http\Requests\Task;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'project_id' => ['sometimes', 'required', 'integer', 'exists:projects,id'],
            'assigned_to' => ['sometimes', 'required', 'integer', 'exists:users,id'],
            'priority' => ['sometimes', 'required', 'string', Rule::in(TaskPriority::values())],
            'status' => ['sometimes', 'required', 'string', Rule::in(TaskStatus::values())],
            'due_date' => ['sometimes', 'required', 'date'],
        ];
    }
}
