<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Task\StoreTaskCommentRequest;
use App\Http\Resources\TaskCommentResource;
use App\Models\Task;
use App\Services\TaskService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;

class TaskCommentController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly TaskService $taskService
    ) {}

    /**
     * Add a comment to an accessible task.
     */
    public function store(StoreTaskCommentRequest $request, Task $task): JsonResponse
    {
        $this->authorize('comment', $task);

        $comment = $this->taskService->addComment(
            $request->user(),
            $task,
            $request->validated('comment')
        );

        return $this->successResponse(
            new TaskCommentResource($comment),
            'Comment added successfully.',
            201
        );
    }
}
