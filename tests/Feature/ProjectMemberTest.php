<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProjectMemberTest extends TestCase
{
    use RefreshDatabase;

    public function test_project_owner_can_assign_valid_developers_to_project(): void
    {
        $manager = User::factory()->projectManager()->create();
        $dev1 = User::factory()->developer()->create();
        $dev2 = User::factory()->developer()->create();

        $project = Project::factory()->create(['created_by' => $manager->id]);

        Sanctum::actingAs($manager);

        $response = $this->postJson("/api/projects/{$project->id}/members", [
            'user_ids' => [$dev1->id, $dev2->id],
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data.members');

        $this->assertDatabaseHas('project_members', [
            'project_id' => $project->id,
            'user_id' => $dev1->id,
        ]);
        $this->assertDatabaseHas('project_members', [
            'project_id' => $project->id,
            'user_id' => $dev2->id,
        ]);
    }

    public function test_assigning_non_developer_user_is_rejected(): void
    {
        $manager = User::factory()->projectManager()->create();
        $otherManager = User::factory()->projectManager()->create();
        $admin = User::factory()->admin()->create();
        $project = Project::factory()->create(['created_by' => $manager->id]);

        Sanctum::actingAs($manager);

        $this->postJson("/api/projects/{$project->id}/members", [
            'user_id' => $otherManager->id,
        ])
            ->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['user_ids']]);

        $this->postJson("/api/projects/{$project->id}/members", [
            'user_id' => $admin->id,
        ])
            ->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['user_ids']]);

        $this->postJson("/api/projects/{$project->id}/members", [
            'user_id' => 999999,
        ])
            ->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['user_ids.0']]);
    }

    public function test_assigning_duplicate_member_is_rejected(): void
    {
        $manager = User::factory()->projectManager()->create();
        $developer = User::factory()->developer()->create();
        $project = Project::factory()->create(['created_by' => $manager->id]);
        $project->members()->attach($developer->id);

        Sanctum::actingAs($manager);

        $this->postJson("/api/projects/{$project->id}/members", [
            'user_id' => $developer->id,
        ])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonStructure(['errors' => ['user_ids']]);
    }

    public function test_manager_cannot_assign_members_to_another_managers_project(): void
    {
        $manager1 = User::factory()->projectManager()->create();
        $manager2 = User::factory()->projectManager()->create();
        $developer = User::factory()->developer()->create();
        $project = Project::factory()->create(['created_by' => $manager2->id]);

        Sanctum::actingAs($manager1);

        $this->postJson("/api/projects/{$project->id}/members", [
            'user_id' => $developer->id,
        ])->assertForbidden();
    }

    public function test_developer_cannot_assign_members_to_project(): void
    {
        $manager = User::factory()->projectManager()->create();
        $dev1 = User::factory()->developer()->create();
        $dev2 = User::factory()->developer()->create();
        $project = Project::factory()->create(['created_by' => $manager->id]);
        $project->members()->attach($dev1->id);

        Sanctum::actingAs($dev1);

        $this->postJson("/api/projects/{$project->id}/members", [
            'user_id' => $dev2->id,
        ])->assertForbidden();
    }
}
