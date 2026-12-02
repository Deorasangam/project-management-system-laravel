<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;

class TaskPolicy
{
    /**
     * All authenticated users can list tasks (scoped in query).
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Admin views all; PM views tasks in own projects; Developer views own assigned tasks.
     */
    public function view(User $user, Task $task): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->isProjectManager()) {
            return $this->ownsTaskProject($user, $task);
        }

        if ($user->isDeveloper()) {
            return $task->assigned_to === $user->id;
        }

        return false;
    }

    /**
     * Admin and Project Manager can create tasks (PM only in their own projects).
     */
    public function create(User $user, ?Project $project = null): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if (! $user->isProjectManager()) {
            return false;
        }

        return $project === null || $project->created_by === $user->id;
    }

    /**
     * Admin updates any; PM updates tasks in own projects; Developer updates only assigned tasks.
     */
    public function update(User $user, Task $task): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->isProjectManager()) {
            return $this->ownsTaskProject($user, $task);
        }

        if ($user->isDeveloper()) {
            return $task->assigned_to === $user->id;
        }

        return false;
    }

    /**
     * Same visibility as update for status changes; transition/reopen rules are enforced in TaskService.
     */
    public function updateStatus(User $user, Task $task): bool
    {
        return $this->update($user, $task);
    }

    /**
     * Developers cannot delete tasks. Only Admin or owning Project Manager can delete tasks.
     */
    public function delete(User $user, Task $task): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->isProjectManager()) {
            return $this->ownsTaskProject($user, $task);
        }

        return false;
    }

    /**
     * Users can comment only on tasks they are authorized to access.
     */
    public function comment(User $user, Task $task): bool
    {
        return $this->view($user, $task);
    }

    private function ownsTaskProject(User $user, Task $task): bool
    {
        if ($task->relationLoaded('project')) {
            return $task->project?->created_by === $user->id;
        }

        return $task->project()->where('created_by', $user->id)->exists();
    }
}
