<?php

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_calculates_system_wide_metrics_and_zero_task_project_for_admin(): void
    {
        $admin = User::factory()->admin()->create();
        $manager1 = User::factory()->projectManager()->create();
        $manager2 = User::factory()->projectManager()->create();
        $dev1 = User::factory()->developer()->create();
        $dev2 = User::factory()->developer()->create();

        // Project 1: 4 tasks (2 completed, 1 pending overdue, 1 pending not overdue -> 50%)
        $project1 = Project::factory()->create([
            'name' => 'Project One',
            'created_by' => $manager1->id,
            'start_date' => now()->subDays(20)->toDateString(),
            'end_date' => now()->addDays(20)->toDateString(),
        ]);
        $project1->members()->attach([$dev1->id, $dev2->id]);

        Task::factory()->create([
            'project_id' => $project1->id,
            'assigned_to' => $dev1->id,
            'status' => TaskStatus::Completed->value,
            'due_date' => now()->subDays(5)->toDateString(), // Completed past due -> NOT overdue
        ]);
        Task::factory()->create([
            'project_id' => $project1->id,
            'assigned_to' => $dev1->id,
            'status' => TaskStatus::Completed->value,
            'due_date' => now()->addDays(5)->toDateString(),
        ]);
        Task::factory()->create([
            'project_id' => $project1->id,
            'assigned_to' => $dev2->id,
            'status' => TaskStatus::InProgress->value,
            'due_date' => now()->subDays(2)->toDateString(), // Overdue
        ]);
        Task::factory()->create([
            'project_id' => $project1->id,
            'assigned_to' => $dev2->id,
            'status' => TaskStatus::Todo->value,
            'due_date' => now()->addDays(5)->toDateString(),
        ]);

        // Project 2: 0 tasks -> 0%
        $project2 = Project::factory()->create([
            'name' => 'Empty Project',
            'created_by' => $manager2->id,
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(15)->toDateString(),
        ]);

        Sanctum::actingAs($admin);

        $response = $this->getJson('/api/dashboard');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.total_projects', 2)
            ->assertJsonPath('data.total_tasks', 4)
            ->assertJsonPath('data.completed_tasks', 2)
            ->assertJsonPath('data.pending_tasks', 2)
            ->assertJsonPath('data.overdue_tasks', 1)
            ->assertJsonPath('data.project_wise_completion.0.project_id', $project1->id)
            ->assertJsonPath('data.project_wise_completion.0.completion_percentage', 50)
            ->assertJsonPath('data.project_wise_completion.1.project_id', $project2->id)
            ->assertJsonPath('data.project_wise_completion.1.completion_percentage', 0);
    }

    public function test_dashboard_is_scoped_by_project_manager_and_developer_roles(): void
    {
        $manager1 = User::factory()->projectManager()->create();
        $manager2 = User::factory()->projectManager()->create();
        $dev1 = User::factory()->developer()->create();
        $dev2 = User::factory()->developer()->create();

        $pm1Project = Project::factory()->create([
            'name' => 'PM1 Project',
            'created_by' => $manager1->id,
            'start_date' => now()->subDays(10)->toDateString(),
            'end_date' => now()->addDays(20)->toDateString(),
        ]);
        $pm1Project->members()->attach([$dev1->id, $dev2->id]);

        $pm2Project = Project::factory()->create([
            'name' => 'PM2 Project',
            'created_by' => $manager2->id,
            'start_date' => now()->subDays(10)->toDateString(),
            'end_date' => now()->addDays(20)->toDateString(),
        ]);
        $pm2Project->members()->attach([$dev2->id]);

        // PM1 tasks: 1 completed (dev1), 1 overdue todo (dev2)
        Task::factory()->create([
            'project_id' => $pm1Project->id,
            'assigned_to' => $dev1->id,
            'status' => TaskStatus::Completed->value,
            'due_date' => now()->addDays(3)->toDateString(),
        ]);
        Task::factory()->create([
            'project_id' => $pm1Project->id,
            'assigned_to' => $dev2->id,
            'status' => TaskStatus::Todo->value,
            'due_date' => now()->subDays(1)->toDateString(),
        ]);

        // PM2 task: 1 pending (dev2)
        Task::factory()->create([
            'project_id' => $pm2Project->id,
            'assigned_to' => $dev2->id,
            'status' => TaskStatus::InProgress->value,
            'due_date' => now()->addDays(4)->toDateString(),
        ]);

        // PM1 only sees PM1 Project
        Sanctum::actingAs($manager1);
        $this->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('data.total_projects', 1)
            ->assertJsonPath('data.total_tasks', 2)
            ->assertJsonPath('data.completed_tasks', 1)
            ->assertJsonPath('data.pending_tasks', 1)
            ->assertJsonPath('data.overdue_tasks', 1)
            ->assertJsonCount(1, 'data.project_wise_completion')
            ->assertJsonPath('data.project_wise_completion.0.completion_percentage', 50);

        // Dev1 only sees PM1 Project & Dev1's 1 completed task (100% of Dev1's tasks)
        Sanctum::actingAs($dev1);
        $this->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('data.total_projects', 1)
            ->assertJsonPath('data.total_tasks', 1)
            ->assertJsonPath('data.completed_tasks', 1)
            ->assertJsonPath('data.pending_tasks', 0)
            ->assertJsonPath('data.overdue_tasks', 0)
            ->assertJsonCount(1, 'data.project_wise_completion')
            ->assertJsonPath('data.project_wise_completion.0.completion_percentage', 100);
    }
}
