<?php

namespace Database\Seeders;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\UserRole;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database with realistic sample data.
     */
    public function run(): void
    {
        $admin = User::query()->create([
            'name' => 'System Admin',
            'email' => 'admin@example.com',
            'password' => Hash::make('password123'),
            'role' => UserRole::Admin->value,
            'email_verified_at' => now(),
        ]);

        $manager = User::query()->create([
            'name' => 'Sarah Jenkins',
            'email' => 'manager@example.com',
            'password' => Hash::make('password123'),
            'role' => UserRole::ProjectManager->value,
            'email_verified_at' => now(),
        ]);

        $dev1 = User::query()->create([
            'name' => 'Alex Rivera',
            'email' => 'dev1@example.com',
            'password' => Hash::make('password123'),
            'role' => UserRole::Developer->value,
            'email_verified_at' => now(),
        ]);

        $dev2 = User::query()->create([
            'name' => 'Priya Nair',
            'email' => 'dev2@example.com',
            'password' => Hash::make('password123'),
            'role' => UserRole::Developer->value,
            'email_verified_at' => now(),
        ]);

        $dev3 = User::query()->create([
            'name' => 'Liam Chen',
            'email' => 'dev3@example.com',
            'password' => Hash::make('password123'),
            'role' => UserRole::Developer->value,
            'email_verified_at' => now(),
        ]);

        // Project 1: Active project managed by Sarah Jenkins
        $ecommerceProject = Project::query()->create([
            'name' => 'E-Commerce Platform Revamp',
            'description' => 'Migrate storefront APIs to Laravel REST architecture with Sanctum auth.',
            'start_date' => now()->subDays(15)->toDateString(),
            'end_date' => now()->addDays(30)->toDateString(),
            'created_by' => $manager->id,
        ]);
        $ecommerceProject->members()->attach([$dev1->id, $dev2->id]);

        // Project 2: Mobile Banking API managed by Sarah Jenkins
        $bankingProject = Project::query()->create([
            'name' => 'Mobile Banking API',
            'description' => 'Core ledger endpoints, transaction auditing, and security hardening.',
            'start_date' => now()->subDays(10)->toDateString(),
            'end_date' => now()->addDays(45)->toDateString(),
            'created_by' => $manager->id,
        ]);
        $bankingProject->members()->attach([$dev2->id, $dev3->id]);

        // Project 3: Zero-task project created by Admin (demonstrates 0% completion)
        $analyticsProject = Project::query()->create([
            'name' => 'Internal Analytics Portal',
            'description' => 'Initial planning phase project with no tasks yet.',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(60)->toDateString(),
            'created_by' => $admin->id,
        ]);
        $analyticsProject->members()->attach([$dev1->id]);

        // Sample Tasks
        $task1 = Task::query()->create([
            'title' => 'Implement Sanctum Authentication',
            'description' => 'Create login and logout endpoints with personal access tokens.',
            'project_id' => $ecommerceProject->id,
            'assigned_to' => $dev1->id,
            'priority' => TaskPriority::High->value,
            'status' => TaskStatus::Completed->value,
            'due_date' => now()->subDays(3)->toDateString(),
        ]);

        $task2 = Task::query()->create([
            'title' => 'Build Product Catalog Filter API',
            'description' => 'Support database-level search, category filter, and pagination.',
            'project_id' => $ecommerceProject->id,
            'assigned_to' => $dev1->id,
            'priority' => TaskPriority::High->value,
            'status' => TaskStatus::InProgress->value,
            'due_date' => now()->subDays(1)->toDateString(), // Overdue task
        ]);

        $task3 = Task::query()->create([
            'title' => 'Design Checkout Order Validation',
            'description' => 'Validate cart totals and stock counts inside DB transactions.',
            'project_id' => $ecommerceProject->id,
            'assigned_to' => $dev2->id,
            'priority' => TaskPriority::Medium->value,
            'status' => TaskStatus::Todo->value,
            'due_date' => now()->addDays(10)->toDateString(),
        ]);

        $task4 = Task::query()->create([
            'title' => 'Ledger Transfer Idempotency Keys',
            'description' => 'Ensure transfer endpoints handle duplicate submission safely.',
            'project_id' => $bankingProject->id,
            'assigned_to' => $dev2->id,
            'priority' => TaskPriority::High->value,
            'status' => TaskStatus::Completed->value,
            'due_date' => now()->addDays(5)->toDateString(),
        ]);

        $task5 = Task::query()->create([
            'title' => 'Add Transaction Statement Export',
            'description' => 'Implement paginated statement retrieval for mobile clients.',
            'project_id' => $bankingProject->id,
            'assigned_to' => $dev3->id,
            'priority' => TaskPriority::Low->value,
            'status' => TaskStatus::Todo->value,
            'due_date' => now()->addDays(15)->toDateString(),
        ]);

        // Sample Task Comments
        TaskComment::query()->create([
            'task_id' => $task1->id,
            'user_id' => $dev1->id,
            'comment' => 'Sanctum token issuance and revocation endpoints are complete and tested.',
        ]);

        TaskComment::query()->create([
            'task_id' => $task1->id,
            'user_id' => $manager->id,
            'comment' => 'Verified token revocation works cleanly. Great job!',
        ]);

        TaskComment::query()->create([
            'task_id' => $task2->id,
            'user_id' => $dev1->id,
            'comment' => 'Working on composite index optimization for catalog queries.',
        ]);

        TaskComment::query()->create([
            'task_id' => $task4->id,
            'user_id' => $dev2->id,
            'comment' => 'Wrapped ledger debit/credit operations inside DB::transaction.',
        ]);
    }
}
