<?php

namespace Tests\Unit;

use App\Enums\UserRole;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RelationshipTest extends TestCase
{
    use RefreshDatabase;

    public function test_eloquent_relationships_work_correctly(): void
    {
        $manager = User::factory()->projectManager()->create();
        $developer = User::factory()->developer()->create();

        $project = Project::factory()->create([
            'created_by' => $manager->id,
        ]);

        $project->developers()->attach($developer->id);

        $task = Task::factory()->create([
            'project_id' => $project->id,
            'assigned_to' => $developer->id,
        ]);

        $comment = TaskComment::factory()->create([
            'task_id' => $task->id,
            'user_id' => $developer->id,
        ]);

        // User relationships
        $this->assertTrue($manager->createdProjects->contains($project));
        $this->assertTrue($developer->projects->contains($project));
        $this->assertTrue($developer->assignedTasks->contains($task));
        $this->assertTrue($developer->taskComments->contains($comment));
        $this->assertSame(UserRole::ProjectManager, $manager->role);

        // Project relationships
        $this->assertTrue($project->creator->is($manager));
        $this->assertTrue($project->developers->contains($developer));
        $this->assertTrue($project->tasks->contains($task));

        // Task relationships
        $this->assertTrue($task->project->is($project));
        $this->assertTrue($task->assignedDeveloper->is($developer));
        $this->assertTrue($task->comments->contains($comment));

        // TaskComment relationships
        $this->assertTrue($comment->task->is($task));
        $this->assertTrue($comment->user->is($developer));
    }
}
