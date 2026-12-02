<?php

namespace App\Services;

use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class TaskService
{
    /**
     * List, search, filter, and paginate tasks based on user role and query parameters.
     *
     * @param  array<string, mixed>  $filters
     */
    public function listForUser(User $user, array $filters, int $perPage = 15): LengthAwarePaginator
    {
        $query = Task::query()
            ->with(['project', 'assignedDeveloper'])
            ->withCount('comments');

        if ($user->isProjectManager()) {
            $query->whereHas('project', function ($q) use ($user): void {
                $q->where('created_by', $user->id);
            });
        } elseif ($user->isDeveloper()) {
            $query->where('assigned_to', $user->id);
        }

        if (! empty($filters['search'])) {
            $search = addcslashes(trim((string) $filters['search']), '%_\\');
            $query->where('title', 'like', '%'.$search.'%');
        }

        $projectId = $filters['project_id'] ?? $filters['project'] ?? null;
        if (! empty($projectId)) {
            $query->where('project_id', (int) $projectId);
        }

        $developerId = $filters['assigned_to'] ?? $filters['developer_id'] ?? $filters['developer'] ?? null;
        if (! empty($developerId)) {
            $query->where('assigned_to', (int) $developerId);
        }

        if (! empty($filters['status'])) {
            $query->where('status', (string) $filters['status']);
        }

        if (! empty($filters['priority'])) {
            $query->where('priority', (string) $filters['priority']);
        }

        return $query->orderBy('due_date')->latest('id')->paginate($perPage);
    }

    /**
     * Create a task while enforcing project ownership, developer membership, and due date rules.
     *
     * @param  array<string, mixed>  $data
     */
    public function createTask(User $actor, array $data): Task
    {
        return DB::transaction(function () use ($actor, $data): Task {
            $project = Project::query()->findOrFail((int) $data['project_id']);

            Gate::forUser($actor)->authorize('create', [Task::class, $project]);

            $this->ensureDeveloperIsProjectMember($project, (int) $data['assigned_to']);
            $this->ensureDueDateWithinProjectRange($project, (string) $data['due_date']);

            $task = Task::query()->create([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'project_id' => $project->id,
                'assigned_to' => (int) $data['assigned_to'],
                'priority' => $data['priority'] ?? 'medium',
                'status' => $data['status'] ?? TaskStatus::Todo->value,
                'due_date' => $data['due_date'],
            ]);

            return $task->load(['project', 'assignedDeveloper'])->loadCount('comments');
        });
    }

    /**
     * Update a task while enforcing role restrictions and business rules.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateTask(User $actor, Task $task, array $data): Task
    {
        return DB::transaction(function () use ($actor, $task, $data): Task {
            $task->loadMissing('project');

            if ($actor->isDeveloper()) {
                if (
                    (isset($data['project_id']) && (int) $data['project_id'] !== $task->project_id)
                    || (isset($data['assigned_to']) && (int) $data['assigned_to'] !== $task->assigned_to)
                ) {
                    throw new AuthorizationException('Developers cannot reassign tasks or change the task project.');
                }
            }

            $targetProject = isset($data['project_id']) && (int) $data['project_id'] !== $task->project_id
                ? Project::query()->findOrFail((int) $data['project_id'])
                : $task->project;

            if ($targetProject->id !== $task->project_id) {
                Gate::forUser($actor)->authorize('create', [Task::class, $targetProject]);
            }

            $targetAssigneeId = isset($data['assigned_to']) ? (int) $data['assigned_to'] : $task->assigned_to;
            if ($targetAssigneeId !== $task->assigned_to || $targetProject->id !== $task->project_id) {
                $this->ensureDeveloperIsProjectMember($targetProject, $targetAssigneeId);
            }

            $targetDueDate = $data['due_date'] ?? $task->due_date->toDateString();
            $this->ensureDueDateWithinProjectRange($targetProject, (string) $targetDueDate);

            if (isset($data['status'])) {
                $this->validateStatusTransition($actor, $task, (string) $data['status']);
            }

            $task->fill([
                'title' => $data['title'] ?? $task->title,
                'description' => array_key_exists('description', $data) ? $data['description'] : $task->description,
                'project_id' => $targetProject->id,
                'assigned_to' => $targetAssigneeId,
                'priority' => $data['priority'] ?? $task->priority,
                'status' => $data['status'] ?? $task->status,
                'due_date' => $targetDueDate,
            ]);

            $task->save();

            return $task->load(['project', 'assignedDeveloper'])->loadCount('comments');
        });
    }

    /**
     * Update only the task status while enforcing transition and reopen rules.
     */
    public function updateTaskStatus(User $actor, Task $task, string $newStatus): Task
    {
        return DB::transaction(function () use ($actor, $task, $newStatus): Task {
            $this->validateStatusTransition($actor, $task, $newStatus);

            $task->status = $newStatus;
            $task->save();

            return $task->load(['project', 'assignedDeveloper'])->loadCount('comments');
        });
    }

    /**
     * Delete a task inside a database transaction.
     */
    public function deleteTask(Task $task): void
    {
        DB::transaction(function () use ($task): void {
            $task->delete();
        });
    }

    /**
     * Add a comment to a task inside a database transaction.
     */
    public function addComment(User $actor, Task $task, string $comment): TaskComment
    {
        return DB::transaction(function () use ($actor, $task, $comment): TaskComment {
            $taskComment = TaskComment::query()->create([
                'task_id' => $task->id,
                'user_id' => $actor->id,
                'comment' => $comment,
            ]);

            return $taskComment->load('user');
        });
    }

    /**
     * Ensure the assigned user is a developer and a member of the project.
     */
    private function ensureDeveloperIsProjectMember(Project $project, int $userId): void
    {
        $assignee = User::query()->find($userId);

        if (! $assignee || ! $assignee->isDeveloper()) {
            throw ValidationException::withMessages([
                'assigned_to' => ['Tasks can only be assigned to users with the developer role.'],
            ]);
        }

        $isMember = $project->members()
            ->where('users.id', $assignee->id)
            ->exists();

        if (! $isMember) {
            throw ValidationException::withMessages([
                'assigned_to' => ['The assigned developer must be a member of the selected project.'],
            ]);
        }
    }

    /**
     * Ensure the task due date falls within the project's start and end dates (inclusive).
     */
    private function ensureDueDateWithinProjectRange(Project $project, string $dueDate): void
    {
        $due = Carbon::parse($dueDate)->startOfDay();
        $start = $project->start_date->copy()->startOfDay();
        $end = $project->end_date->copy()->startOfDay();

        if ($due->lt($start) || $due->gt($end)) {
            throw ValidationException::withMessages([
                'due_date' => [
                    sprintf(
                        'The task due date must fall between %s and %s.',
                        $start->toDateString(),
                        $end->toDateString()
                    ),
                ],
            ]);
        }
    }

    /**
     * Enforce status transition rules for Developers vs Admins/Project Managers.
     */
    private function validateStatusTransition(User $actor, Task $task, string $newStatus): void
    {
        $currentStatus = $task->status instanceof TaskStatus ? $task->status->value : (string) $task->status;

        if ($currentStatus === $newStatus) {
            return;
        }

        // Rule 7: Only Admin or Project Manager can reopen a completed task.
        if ($currentStatus === TaskStatus::Completed->value && $newStatus !== TaskStatus::Completed->value) {
            if ($actor->isDeveloper()) {
                throw new AuthorizationException('Only an Admin or Project Manager can reopen a completed task.');
            }
        }

        // Rule 6: Developers cannot move a task directly from todo to completed.
        if (
            $actor->isDeveloper()
            && $currentStatus === TaskStatus::Todo->value
            && $newStatus === TaskStatus::Completed->value
        ) {
            throw ValidationException::withMessages([
                'status' => ['Developers cannot move a task directly from todo to completed. Transition to in_progress first.'],
            ]);
        }
    }
}
