<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Project\AssignProjectMembersRequest;
use App\Http\Requests\Project\StoreProjectRequest;
use App\Http\Requests\Project\UpdateProjectRequest;
use App\Http\Resources\ProjectResource;
use App\Models\Project;
use App\Services\ProjectService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProjectController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly ProjectService $projectService
    ) {}

    /**
     * List projects scoped by user role.
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Project::class);

        $perPage = min(max((int) $request->integer('per_page', 15), 1), 100);
        $projects = $this->projectService->listForUser($request->user(), $perPage);

        return $this->paginatedResponse(
            $projects,
            ProjectResource::collection($projects),
            'Projects retrieved successfully.'
        );
    }

    /**
     * Create a new project.
     */
    public function store(StoreProjectRequest $request): JsonResponse
    {
        $this->authorize('create', Project::class);

        $project = $this->projectService->createProject($request->user(), $request->validated());

        return $this->successResponse(
            new ProjectResource($project),
            'Project created successfully.',
            201
        );
    }

    /**
     * Display a specific project along with its related tasks.
     */
    public function show(Request $request, Project $project): JsonResponse
    {
        $this->authorize('view', $project);

        $project = $this->projectService->getProjectDetails($project, $request->user());

        return $this->successResponse(
            new ProjectResource($project),
            'Project retrieved successfully.'
        );
    }

    /**
     * Update an existing project.
     */
    public function update(UpdateProjectRequest $request, Project $project): JsonResponse
    {
        $this->authorize('update', $project);

        $updatedProject = $this->projectService->updateProject($project, $request->validated());

        return $this->successResponse(
            new ProjectResource($updatedProject),
            'Project updated successfully.'
        );
    }

    /**
     * Delete a project.
     */
    public function destroy(Project $project): JsonResponse
    {
        $this->authorize('delete', $project);

        $this->projectService->deleteProject($project);

        return $this->successResponse(null, 'Project deleted successfully.');
    }

    /**
     * Assign one or more developers to a project.
     */
    public function assignMembers(AssignProjectMembersRequest $request, Project $project): JsonResponse
    {
        $this->authorize('assignMembers', $project);

        $updatedProject = $this->projectService->assignMembers(
            $project,
            $request->validated('user_ids')
        );

        return $this->successResponse(
            new ProjectResource($updatedProject),
            'Developers assigned to project successfully.'
        );
    }
}
