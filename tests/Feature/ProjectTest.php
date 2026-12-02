<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProjectTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_and_project_manager_can_create_projects(): void
    {
        $admin = User::factory()->admin()->create();
        $manager = User::factory()->projectManager()->create();

        Sanctum::actingAs($manager);
        $managerResponse = $this->postJson('/api/projects', [
            'name' => 'Alpha Launch',
            'description' => 'Initial release roadmap',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ]);

        $managerResponse->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'Alpha Launch')
            ->assertJsonPath('data.created_by', $manager->id);

        Sanctum::actingAs($admin);
        $adminResponse = $this->postJson('/api/projects', [
            'name' => 'Beta Platform',
            'description' => 'Admin created project',
            'start_date' => '2026-12-05',
            'end_date' => '2027-01-15',
        ]);

        $adminResponse->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.created_by', $admin->id);
    }

    public function test_project_validation_rejects_end_date_before_start_date(): void
    {
        $manager = User::factory()->projectManager()->create();
        Sanctum::actingAs($manager);

        $response = $this->postJson('/api/projects', [
            'name' => 'Invalid Dates Project',
            'start_date' => '2026-12-20',
            'end_date' => '2026-12-10',
        ]);

        $response->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonStructure(['errors' => ['end_date']]);
    }

    public function test_project_update_validates_end_date_against_existing_start_date(): void
    {
        $manager = User::factory()->projectManager()->create();
        $project = Project::factory()->create([
            'created_by' => $manager->id,
            'start_date' => '2026-12-15',
            'end_date' => '2026-12-30',
        ]);

        Sanctum::actingAs($manager);

        $this->putJson("/api/projects/{$project->id}", [
            'end_date' => '2026-12-01',
        ])
            ->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['end_date']]);
    }

    public function test_project_update_rejects_dates_that_exclude_existing_tasks(): void
    {
        $manager = User::factory()->projectManager()->create();
        $developer = User::factory()->developer()->create();
        $project = Project::factory()->create([
            'created_by' => $manager->id,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ]);
        $project->members()->attach($developer->id);

        Task::factory()->create([
            'project_id' => $project->id,
            'assigned_to' => $developer->id,
            'due_date' => '2026-12-25',
        ]);

        Sanctum::actingAs($manager);

        $this->putJson("/api/projects/{$project->id}", [
            'end_date' => '2026-12-20',
        ])
            ->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['end_date']]);
    }

    public function test_developer_cannot_create_update_or_delete_projects(): void
    {
        $manager = User::factory()->projectManager()->create();
        $developer = User::factory()->developer()->create();

        $project = Project::factory()->create(['created_by' => $manager->id]);
        $project->members()->attach($developer->id);

        Sanctum::actingAs($developer);

        $this->postJson('/api/projects', [
            'name' => 'Dev Project',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ])->assertForbidden();

        $this->putJson("/api/projects/{$project->id}", [
            'name' => 'Hacked Name',
        ])->assertForbidden();

        $this->deleteJson("/api/projects/{$project->id}")
            ->assertForbidden();
    }

    public function test_project_manager_cannot_view_update_or_delete_another_managers_project(): void
    {
        $manager1 = User::factory()->projectManager()->create();
        $manager2 = User::factory()->projectManager()->create();

        $project1 = Project::factory()->create(['created_by' => $manager1->id]);
        $project2 = Project::factory()->create(['created_by' => $manager2->id]);

        Sanctum::actingAs($manager1);

        $this->getJson('/api/projects')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $project1->id);

        $this->getJson("/api/projects/{$project2->id}")->assertForbidden();
        $this->putJson("/api/projects/{$project2->id}", ['name' => 'No Access'])->assertForbidden();
        $this->deleteJson("/api/projects/{$project2->id}")->assertForbidden();
    }

    public function test_developer_can_view_only_assigned_projects_and_own_tasks_in_project_details(): void
    {
        $manager = User::factory()->projectManager()->create();
        $dev1 = User::factory()->developer()->create();
        $dev2 = User::factory()->developer()->create();

        $assignedProject = Project::factory()->create([
            'created_by' => $manager->id,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ]);
        $assignedProject->members()->attach([$dev1->id, $dev2->id]);

        $unassignedProject = Project::factory()->create([
            'created_by' => $manager->id,
        ]);

        $dev1Task = Task::factory()->create([
            'project_id' => $assignedProject->id,
            'assigned_to' => $dev1->id,
            'due_date' => '2026-12-10',
        ]);
        Task::factory()->create([
            'project_id' => $assignedProject->id,
            'assigned_to' => $dev2->id,
            'due_date' => '2026-12-12',
        ]);

        Sanctum::actingAs($dev1);

        $this->getJson('/api/projects')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $assignedProject->id);

        $this->getJson("/api/projects/{$assignedProject->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.tasks')
            ->assertJsonPath('data.tasks.0.id', $dev1Task->id);

        $this->getJson("/api/projects/{$unassignedProject->id}")
            ->assertForbidden();
    }

    public function test_admin_can_manage_any_project(): void
    {
        $admin = User::factory()->admin()->create();
        $manager = User::factory()->projectManager()->create();
        $project = Project::factory()->create(['created_by' => $manager->id]);

        Sanctum::actingAs($admin);

        $this->getJson("/api/projects/{$project->id}")->assertOk();

        $this->putJson("/api/projects/{$project->id}", [
            'name' => 'Admin Updated Project',
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Admin Updated Project');

        $this->deleteJson("/api/projects/{$project->id}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('projects', ['id' => $project->id]);
    }
}
