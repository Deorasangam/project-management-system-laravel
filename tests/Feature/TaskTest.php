<?php

namespace Tests\Feature;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TaskTest extends TestCase
{
    use RefreshDatabase;

    public function test_project_manager_can_create_task_for_member_developer_within_project_dates(): void
    {
        $manager = User::factory()->projectManager()->create();
        $developer = User::factory()->developer()->create();
        $project = Project::factory()->create([
            'created_by' => $manager->id,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ]);
        $project->members()->attach($developer->id);

        Sanctum::actingAs($manager);

        $response = $this->postJson('/api/tasks', [
            'title' => 'Implement Task API',
            'description' => 'Build REST endpoints',
            'project_id' => $project->id,
            'assigned_to' => $developer->id,
            'priority' => TaskPriority::High->value,
            'status' => TaskStatus::Todo->value,
            'due_date' => '2026-12-15',
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.title', 'Implement Task API')
            ->assertJsonPath('data.priority', 'high')
            ->assertJsonPath('data.status', 'todo')
            ->assertJsonPath('data.assigned_to', $developer->id);
    }

    public function test_task_cannot_be_assigned_to_non_member_developer(): void
    {
        $manager = User::factory()->projectManager()->create();
        $outsiderDev = User::factory()->developer()->create();
        $project = Project::factory()->create([
            'created_by' => $manager->id,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ]);

        Sanctum::actingAs($manager);

        $this->postJson('/api/tasks', [
            'title' => 'Invalid Assignee Task',
            'project_id' => $project->id,
            'assigned_to' => $outsiderDev->id,
            'priority' => 'medium',
            'due_date' => '2026-12-15',
        ])
            ->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['assigned_to']]);
    }

    public function test_task_due_date_must_fall_within_project_start_and_end_dates(): void
    {
        $manager = User::factory()->projectManager()->create();
        $developer = User::factory()->developer()->create();
        $project = Project::factory()->create([
            'created_by' => $manager->id,
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-20',
        ]);
        $project->members()->attach($developer->id);

        Sanctum::actingAs($manager);

        // Before start date
        $this->postJson('/api/tasks', [
            'title' => 'Too Early',
            'project_id' => $project->id,
            'assigned_to' => $developer->id,
            'due_date' => '2026-12-09',
        ])
            ->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['due_date']]);

        // After end date
        $this->postJson('/api/tasks', [
            'title' => 'Too Late',
            'project_id' => $project->id,
            'assigned_to' => $developer->id,
            'due_date' => '2026-12-21',
        ])
            ->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['due_date']]);

        // Exact boundary dates succeed
        $this->postJson('/api/tasks', [
            'title' => 'Exact End Date',
            'project_id' => $project->id,
            'assigned_to' => $developer->id,
            'due_date' => '2026-12-20',
        ])->assertCreated();
    }

    public function test_developer_can_only_access_and_update_own_assigned_tasks(): void
    {
        $manager = User::factory()->projectManager()->create();
        $dev1 = User::factory()->developer()->create();
        $dev2 = User::factory()->developer()->create();
        $project = Project::factory()->create([
            'created_by' => $manager->id,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ]);
        $project->members()->attach([$dev1->id, $dev2->id]);

        $dev1Task = Task::factory()->create([
            'project_id' => $project->id,
            'assigned_to' => $dev1->id,
            'status' => TaskStatus::Todo->value,
            'due_date' => '2026-12-10',
        ]);
        $dev2Task = Task::factory()->create([
            'project_id' => $project->id,
            'assigned_to' => $dev2->id,
            'status' => TaskStatus::Todo->value,
            'due_date' => '2026-12-12',
        ]);

        Sanctum::actingAs($dev1);

        // Only sees own task
        $this->getJson('/api/tasks')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $dev1Task->id);

        // Can view and update own task
        $this->getJson("/api/tasks/{$dev1Task->id}")->assertOk();
        $this->putJson("/api/tasks/{$dev1Task->id}", [
            'title' => 'Updated by Dev1',
        ])
            ->assertOk()
            ->assertJsonPath('data.title', 'Updated by Dev1');

        // Cannot reassign own task
        $this->putJson("/api/tasks/{$dev1Task->id}", [
            'assigned_to' => $dev2->id,
        ])->assertForbidden();

        // Cannot access or modify dev2's task
        $this->getJson("/api/tasks/{$dev2Task->id}")->assertForbidden();
        $this->putJson("/api/tasks/{$dev2Task->id}", ['title' => 'Hack'])->assertForbidden();
        $this->patchJson("/api/tasks/{$dev2Task->id}/status", ['status' => 'in_progress'])->assertForbidden();
    }

    public function test_developer_cannot_delete_tasks_but_admin_and_owner_pm_can(): void
    {
        $admin = User::factory()->admin()->create();
        $manager = User::factory()->projectManager()->create();
        $dev = User::factory()->developer()->create();
        $project = Project::factory()->create([
            'created_by' => $manager->id,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ]);
        $project->members()->attach($dev->id);

        $task1 = Task::factory()->create([
            'project_id' => $project->id,
            'assigned_to' => $dev->id,
            'due_date' => '2026-12-15',
        ]);
        $task2 = Task::factory()->create([
            'project_id' => $project->id,
            'assigned_to' => $dev->id,
            'due_date' => '2026-12-16',
        ]);

        Sanctum::actingAs($dev);
        $this->deleteJson("/api/tasks/{$task1->id}")->assertForbidden();

        Sanctum::actingAs($manager);
        $this->deleteJson("/api/tasks/{$task1->id}")->assertOk();
        $this->assertDatabaseMissing('tasks', ['id' => $task1->id]);

        Sanctum::actingAs($admin);
        $this->deleteJson("/api/tasks/{$task2->id}")->assertOk();
        $this->assertDatabaseMissing('tasks', ['id' => $task2->id]);
    }

    public function test_developer_cannot_transition_directly_from_todo_to_completed(): void
    {
        $manager = User::factory()->projectManager()->create();
        $dev = User::factory()->developer()->create();
        $project = Project::factory()->create([
            'created_by' => $manager->id,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ]);
        $project->members()->attach($dev->id);

        $task = Task::factory()->create([
            'project_id' => $project->id,
            'assigned_to' => $dev->id,
            'status' => TaskStatus::Todo->value,
            'due_date' => '2026-12-15',
        ]);

        Sanctum::actingAs($dev);

        // Direct todo -> completed is rejected
        $this->patchJson("/api/tasks/{$task->id}/status", [
            'status' => TaskStatus::Completed->value,
        ])
            ->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['status']]);

        // Also rejected via PUT /api/tasks/{id}
        $this->putJson("/api/tasks/{$task->id}", [
            'status' => TaskStatus::Completed->value,
        ])
            ->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['status']]);

        // Valid progression: todo -> in_progress -> completed
        $this->patchJson("/api/tasks/{$task->id}/status", [
            'status' => TaskStatus::InProgress->value,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress');

        $this->patchJson("/api/tasks/{$task->id}/status", [
            'status' => TaskStatus::Completed->value,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');
    }

    public function test_only_admin_or_project_manager_can_reopen_completed_task(): void
    {
        $admin = User::factory()->admin()->create();
        $manager = User::factory()->projectManager()->create();
        $dev = User::factory()->developer()->create();
        $project = Project::factory()->create([
            'created_by' => $manager->id,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ]);
        $project->members()->attach($dev->id);

        $task = Task::factory()->create([
            'project_id' => $project->id,
            'assigned_to' => $dev->id,
            'status' => TaskStatus::Completed->value,
            'due_date' => '2026-12-15',
        ]);

        // Developer cannot reopen completed task
        Sanctum::actingAs($dev);
        $this->patchJson("/api/tasks/{$task->id}/status", [
            'status' => TaskStatus::InProgress->value,
        ])->assertForbidden();

        // Project Manager can reopen completed task
        Sanctum::actingAs($manager);
        $this->patchJson("/api/tasks/{$task->id}/status", [
            'status' => TaskStatus::InProgress->value,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress');

        // Mark completed again and verify Admin can reopen
        $task->update(['status' => TaskStatus::Completed->value]);

        Sanctum::actingAs($admin);
        $this->patchJson("/api/tasks/{$task->id}/status", [
            'status' => TaskStatus::Todo->value,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'todo');
    }

    public function test_task_search_filters_and_pagination_work_at_database_level(): void
    {
        $manager = User::factory()->projectManager()->create();
        $dev1 = User::factory()->developer()->create();
        $dev2 = User::factory()->developer()->create();

        $projectA = Project::factory()->create([
            'created_by' => $manager->id,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ]);
        $projectB = Project::factory()->create([
            'created_by' => $manager->id,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ]);
        $projectA->members()->attach([$dev1->id, $dev2->id]);
        $projectB->members()->attach([$dev1->id]);

        Task::factory()->create([
            'title' => 'Build Payment Gateway',
            'project_id' => $projectA->id,
            'assigned_to' => $dev1->id,
            'status' => TaskStatus::InProgress->value,
            'priority' => TaskPriority::High->value,
            'due_date' => '2026-12-10',
        ]);
        Task::factory()->create([
            'title' => 'Build Email Service',
            'project_id' => $projectA->id,
            'assigned_to' => $dev2->id,
            'status' => TaskStatus::Todo->value,
            'priority' => TaskPriority::Low->value,
            'due_date' => '2026-12-12',
        ]);
        Task::factory()->create([
            'title' => 'Audit Payment Logs',
            'project_id' => $projectB->id,
            'assigned_to' => $dev1->id,
            'status' => TaskStatus::InProgress->value,
            'priority' => TaskPriority::High->value,
            'due_date' => '2026-12-14',
        ]);

        Sanctum::actingAs($manager);

        $response = $this->getJson("/api/tasks?search=Payment&status=in_progress&priority=high&project_id={$projectA->id}&assigned_to={$dev1->id}&per_page=1&page=1");

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Build Payment Gateway')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonPath('meta.current_page', 1);

        // Pagination check across all tasks
        $this->getJson('/api/tasks?per_page=2&page=1')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2);

        // Non-existent resource returns standardized 404 JSON
        $this->getJson('/api/tasks/999999')
            ->assertNotFound()
            ->assertJsonPath('success', false);
    }

    public function test_task_creation_requires_valid_project_priority_and_status(): void
    {
        $manager = User::factory()->projectManager()->create();
        $dev = User::factory()->developer()->create();
        $project = Project::factory()->create([
            'created_by' => $manager->id,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ]);
        $project->members()->attach($dev->id);

        Sanctum::actingAs($manager);

        $this->postJson('/api/tasks', [
            'title' => 'Invalid Task',
            'project_id' => 999999,
            'assigned_to' => $dev->id,
            'priority' => 'urgent',
            'status' => 'archived',
            'due_date' => '2026-12-15',
        ])
            ->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['project_id', 'priority', 'status']]);
    }
}
