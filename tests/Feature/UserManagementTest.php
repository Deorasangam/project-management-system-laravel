<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_list_update_and_delete_users(): void
    {
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);

        $createResponse = $this->postJson('/api/users', [
            'name' => 'New Developer',
            'email' => 'newdev@example.com',
            'password' => 'password123',
            'role' => UserRole::Developer->value,
        ]);

        $createResponse->assertCreated()
            ->assertJsonPath('data.email', 'newdev@example.com')
            ->assertJsonPath('data.role', 'developer');

        $newUserId = $createResponse->json('data.id');

        $this->getJson('/api/users')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->putJson("/api/users/{$newUserId}", [
            'role' => UserRole::ProjectManager->value,
        ])
            ->assertOk()
            ->assertJsonPath('data.role', 'project_manager');

        $this->deleteJson("/api/users/{$newUserId}")->assertOk();
        $this->assertDatabaseMissing('users', ['id' => $newUserId]);
    }

    public function test_non_admin_users_cannot_manage_users(): void
    {
        $manager = User::factory()->projectManager()->create();
        $developer = User::factory()->developer()->create();

        Sanctum::actingAs($manager);
        $this->getJson('/api/users')->assertForbidden();
        $this->postJson('/api/users', [
            'name' => 'Blocked',
            'email' => 'blocked@example.com',
            'password' => 'password123',
            'role' => 'developer',
        ])->assertForbidden();

        Sanctum::actingAs($developer);
        $this->getJson('/api/users')->assertForbidden();
        $this->getJson('/api/developers')->assertForbidden();
    }

    public function test_admin_and_project_manager_can_fetch_developers_list(): void
    {
        $manager = User::factory()->projectManager()->create();
        $dev = User::factory()->developer()->create();

        Sanctum::actingAs($manager);

        $this->getJson('/api/developers')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $dev->id);
    }
}
