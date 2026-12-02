<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TaskCommentTest extends TestCase
{
    use RefreshDatabase;

    public function test_assigned_developer_and_owning_manager_can_comment_on_task(): void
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
            'due_date' => '2026-12-15',
        ]);

        Sanctum::actingAs($dev);
        $this->postJson("/api/tasks/{$task->id}/comments", [
            'comment' => 'Started implementation on local branch.',
        ])
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.task_id', $task->id)
            ->assertJsonPath('data.user_id', $dev->id)
            ->assertJsonPath('data.comment', 'Started implementation on local branch.');

        Sanctum::actingAs($manager);
        $this->postJson("/api/tasks/{$task->id}/comments", [
            'comment' => 'Please add unit tests as well.',
        ])
            ->assertCreated()
            ->assertJsonPath('data.user_id', $manager->id);

        $this->assertDatabaseCount('task_comments', 2);
    }

    public function test_unauthorized_user_cannot_comment_on_inaccessible_task(): void
    {
        $manager = User::factory()->projectManager()->create();
        $otherManager = User::factory()->projectManager()->create();
        $dev1 = User::factory()->developer()->create();
        $dev2 = User::factory()->developer()->create();

        $project = Project::factory()->create([
            'created_by' => $manager->id,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ]);
        $project->members()->attach([$dev1->id, $dev2->id]);

        $task = Task::factory()->create([
            'project_id' => $project->id,
            'assigned_to' => $dev1->id,
            'due_date' => '2026-12-15',
        ]);

        Sanctum::actingAs($dev2);
        $this->postJson("/api/tasks/{$task->id}/comments", [
            'comment' => 'Unauthorized developer comment',
        ])->assertForbidden();

        Sanctum::actingAs($otherManager);
        $this->postJson("/api/tasks/{$task->id}/comments", [
            'comment' => 'Unauthorized manager comment',
        ])->assertForbidden();
    }

    public function test_comment_content_is_validated(): void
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
            'due_date' => '2026-12-15',
        ]);

        Sanctum::actingAs($dev);
        $this->postJson("/api/tasks/{$task->id}/comments", [
            'comment' => '',
        ])
            ->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['comment']]);
    }
}
