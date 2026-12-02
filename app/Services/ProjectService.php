<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Project;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProjectService
{
    /**
     * List projects visible to the authenticated user.
     */
    public function listForUser(User $user, int $perPage = 15): LengthAwarePaginator
    {
        $query = Project::query()
            ->with(['creator', 'members'])
            ->withCount(['tasks', 'members']);

        if ($user->isProjectManager()) {
            $query->where('created_by', $user->id);
        } elseif ($user->isDeveloper()) {
            $query->whereHas('members', function ($q) use ($user): void {
                $q->where('users.id', $user->id);
            });
        }

        return $query->latest('id')->paginate($perPage);
    }

    /**
     * Create a new project inside a database transaction.
     *
     * @param  array<string, mixed>  $data
     */
    public function createProject(User $actor, array $data): Project
    {
        return DB::transaction(function () use ($actor, $data): Project {
            $creatorId = $actor->id;

            if ($actor->isAdmin() && ! empty($data['created_by'])) {
                $creator = User::query()->find($data['created_by']);
                if (! $creator || ! $creator->hasRole(UserRole::Admin, UserRole::ProjectManager)) {
                    throw ValidationException::withMessages([
                        'created_by' => ['Project creator must be an Admin or Project Manager.'],
                    ]);
                }
                $creatorId = $creator->id;
            }

            $project = Project::query()->create([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
                'created_by' => $creatorId,
            ]);

            return $project->load(['creator', 'members'])->loadCount(['tasks', 'members']);
        });
    }

    /**
     * Load project details with role-appropriate related tasks.
     */
    public function getProjectDetails(Project $project, User $viewer): Project
    {
        $project->load([
            'creator',
            'members',
            'tasks' => function ($query) use ($viewer): void {
                if ($viewer->isDeveloper()) {
                    $query->where('assigned_to', $viewer->id);
                }

                $query->with('assignedDeveloper')->orderBy('due_date');
            },
        ]);

        return $project;
    }

    /**
     * Update an existing project inside a database transaction.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateProject(Project $project, array $data): Project
    {
        return DB::transaction(function () use ($project, $data): Project {
            $startDate = $data['start_date'] ?? $project->start_date->toDateString();
            $endDate = $data['end_date'] ?? $project->end_date->toDateString();

            if (strtotime((string) $endDate) < strtotime((string) $startDate)) {
                throw ValidationException::withMessages([
                    'end_date' => ['The end date cannot be before the start date.'],
                ]);
            }

            $hasOutOfRangeTasks = $project->tasks()
                ->where(function ($query) use ($startDate, $endDate): void {
                    $query->where('due_date', '<', $startDate)
                        ->orWhere('due_date', '>', $endDate);
                })
                ->exists();

            if ($hasOutOfRangeTasks) {
                throw ValidationException::withMessages([
                    'end_date' => ['Project dates cannot exclude existing tasks whose due dates fall outside the new range.'],
                ]);
            }

            $project->fill([
                'name' => $data['name'] ?? $project->name,
                'description' => array_key_exists('description', $data) ? $data['description'] : $project->description,
                'start_date' => $startDate,
                'end_date' => $endDate,
            ]);

            $project->save();

            return $project->load(['creator', 'members'])->loadCount(['tasks', 'members']);
        });
    }

    /**
     * Delete a project inside a database transaction.
     */
    public function deleteProject(Project $project): void
    {
        DB::transaction(function () use ($project): void {
            $project->delete();
        });
    }

    /**
     * Assign one or more developers to a project inside a database transaction.
     *
     * @param  list<int>  $userIds
     */
    public function assignMembers(Project $project, array $userIds): Project
    {
        return DB::transaction(function () use ($project, $userIds): Project {
            $uniqueIds = array_values(array_unique(array_map('intval', $userIds)));
            $users = User::query()->whereIn('id', $uniqueIds)->get()->keyBy('id');

            $invalidRoleIds = [];
            foreach ($uniqueIds as $userId) {
                $user = $users->get($userId);
                if (! $user || ! $user->isDeveloper()) {
                    $invalidRoleIds[] = $userId;
                }
            }

            if ($invalidRoleIds !== []) {
                throw ValidationException::withMessages([
                    'user_ids' => ['Only users with the developer role can be assigned as project members.'],
                ]);
            }

            $existingIds = $project->members()
                ->whereIn('users.id', $uniqueIds)
                ->pluck('users.id')
                ->all();

            if ($existingIds !== []) {
                throw ValidationException::withMessages([
                    'user_ids' => ['One or more selected developers are already members of this project.'],
                ]);
            }

            $project->members()->attach($uniqueIds);

            return $project->load(['creator', 'members'])->loadCount(['tasks', 'members']);
        });
    }
}
