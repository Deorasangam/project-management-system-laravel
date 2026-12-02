<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\User;

class ProjectPolicy
{
    /**
     * All authenticated users can list projects (scoped in query).
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Admin views all; Project Manager views own; Developer views assigned projects.
     */
    public function view(User $user, Project $project): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->isProjectManager()) {
            return $project->created_by === $user->id;
        }

        if ($user->isDeveloper()) {
            return $project->members()->where('users.id', $user->id)->exists();
        }

        return false;
    }

    /**
     * Only Admin and Project Manager can create projects.
     */
    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->isProjectManager();
    }

    /**
     * Admin can update any project; Project Manager can update only their own.
     */
    public function update(User $user, Project $project): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isProjectManager() && $project->created_by === $user->id;
    }

    /**
     * Admin can delete any project; Project Manager can delete only their own.
     */
    public function delete(User $user, Project $project): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isProjectManager() && $project->created_by === $user->id;
    }

    /**
     * Admin can assign members to any project; Project Manager only to their own.
     */
    public function assignMembers(User $user, Project $project): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isProjectManager() && $project->created_by === $user->id;
    }
}
