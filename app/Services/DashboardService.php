<?php

namespace App\Services;

use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Carbon\Carbon;

class DashboardService
{
    /**
     * Compute role-scoped dashboard summary and project-wise completion percentages.
     *
     * @return array<string, mixed>
     */
    public function getStatistics(User $user): array
    {
        $today = Carbon::today()->toDateString();
        $completedValue = TaskStatus::Completed->value;

        $projectsQuery = Project::query();
        $tasksQuery = Task::query();

        if ($user->isProjectManager()) {
            $projectsQuery->where('created_by', $user->id);
            $tasksQuery->whereHas('project', function ($q) use ($user): void {
                $q->where('created_by', $user->id);
            });
        } elseif ($user->isDeveloper()) {
            $projectsQuery->whereHas('members', function ($q) use ($user): void {
                $q->where('users.id', $user->id);
            });
            $tasksQuery->where('assigned_to', $user->id);
        }

        $taskStats = $tasksQuery->selectRaw(
            'COUNT(*) as total_tasks,
            COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as completed_tasks,
            COALESCE(SUM(CASE WHEN status != ? THEN 1 ELSE 0 END), 0) as pending_tasks,
            COALESCE(SUM(CASE WHEN status != ? AND due_date < ? THEN 1 ELSE 0 END), 0) as overdue_tasks',
            [$completedValue, $completedValue, $completedValue, $today]
        )->first();

        $projects = $projectsQuery
            ->withCount([
                'tasks as total_tasks_count' => function ($q) use ($user): void {
                    if ($user->isDeveloper()) {
                        $q->where('assigned_to', $user->id);
                    }
                },
                'tasks as completed_tasks_count' => function ($q) use ($user, $completedValue): void {
                    if ($user->isDeveloper()) {
                        $q->where('assigned_to', $user->id);
                    }
                    $q->where('status', $completedValue);
                },
            ])
            ->orderBy('id')
            ->get();

        $projectWiseCompletion = $projects->map(function (Project $project): array {
            $totalTasks = (int) $project->total_tasks_count;
            $completedTasks = (int) $project->completed_tasks_count;
            $percentage = $totalTasks > 0 ? round(($completedTasks / $totalTasks) * 100, 2) : 0.0;

            return [
                'project_id' => $project->id,
                'project_name' => $project->name,
                'total_tasks' => $totalTasks,
                'completed_tasks' => $completedTasks,
                'completion_percentage' => $percentage,
            ];
        })->values()->all();

        return [
            'total_projects' => $projects->count(),
            'total_tasks' => (int) ($taskStats?->total_tasks ?? 0),
            'completed_tasks' => (int) ($taskStats?->completed_tasks ?? 0),
            'pending_tasks' => (int) ($taskStats?->pending_tasks ?? 0),
            'overdue_tasks' => (int) ($taskStats?->overdue_tasks ?? 0),
            'project_wise_completion' => $projectWiseCompletion,
        ];
    }
}
