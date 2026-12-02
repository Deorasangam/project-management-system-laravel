<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Task\StoreTaskRequest;
use App\Http\Requests\Task\UpdateTaskRequest;
use App\Http\Requests\Task\UpdateTaskStatusRequest;
use App\Http\Resources\TaskResource;
use App\Models\Task;
use App\Services\TaskService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TaskController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly TaskService $taskService
    ) {}

    /**
     * List, search, filter, and paginate tasks scoped by user role.
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Task::class);

        $perPage = min(max((int) $request->integer('per_page', 15), 1), 100);
        $filters = $request->only([
            'search',
            'project_id',
            'project',
            'assigned_to',
            'developer_id',
            'developer',
            'status',
            'priority',
        ]);

        $tasks = $this->taskService->listForUser($request->user(), $filters, $perPage);

        return $this->paginatedResponse(
            $tasks,
            TaskResource::collection($tasks),
            'Tasks retrieved successfully.'
        );
    }

    /**
     * Create a new task.
     */
    public function store(StoreTaskRequest $request): JsonResponse
    {
        $this->authorize('create', Task::class);

        $task = $this->taskService->createTask($request->user(), $request->validated());

        return $this->successResponse(
            new TaskResource($task),
            'Task created successfully.',
            201
        );
    }

    /**
     * Show a single task with its project, assignee, and comments.
     */
    public function show(Task $task): JsonResponse
    {
        $this->authorize('view', $task);

        $task->load(['project', 'assignedDeveloper', 'comments.user']);

        return $this->successResponse(
            new TaskResource($task),
            'Task retrieved successfully.'
        );
    }

    /**
     * Update an existing task.
     */
    public function update(UpdateTaskRequest $request, Task $task): JsonResponse
    {
        $this->authorize('update', $task);

        $updatedTask = $this->taskService->updateTask($request->user(), $task, $request->validated());

        return $this->successResponse(
            new TaskResource($updatedTask),
            'Task updated successfully.'
        );
    }

    /**
     * Update only the status of an existing task.
     */
    public function updateStatus(UpdateTaskStatusRequest $request, Task $task): JsonResponse
    {
        $this->authorize('updateStatus', $task);

        $updatedTask = $this->taskService->updateTaskStatus(
            $request->user(),
            $task,
            $request->validated('status')
        );

        return $this->successResponse(
            new TaskResource($updatedTask),
            'Task status updated successfully.'
        );
    }

    /**
     * Delete a task (Admin or owning Project Manager only).
     */
    public function destroy(Task $task): JsonResponse
    {
        $this->authorize('delete', $task);

        $this->taskService->deleteTask($task);

        return $this->successResponse(null, 'Task deleted successfully.');
    }
}
