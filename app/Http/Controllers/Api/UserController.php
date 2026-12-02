<?php

namespace App\Http\Controllers\Api;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\User\StoreUserRequest;
use App\Http\Requests\User\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    use ApiResponse;

    /**
     * List all users (Admin only).
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', User::class);

        $perPage = min(max((int) $request->integer('per_page', 15), 1), 100);
        $users = User::query()
            ->when($request->filled('role'), fn ($q) => $q->where('role', $request->string('role')->toString()))
            ->orderBy('id')
            ->paginate($perPage);

        return $this->paginatedResponse(
            $users,
            UserResource::collection($users),
            'Users retrieved successfully.'
        );
    }

    /**
     * List developer accounts for project assignment dropdowns (Admin and Project Manager).
     */
    public function developers(): JsonResponse
    {
        $developers = User::query()
            ->where('role', UserRole::Developer->value)
            ->orderBy('name')
            ->get();

        return $this->successResponse(
            UserResource::collection($developers),
            'Developers retrieved successfully.'
        );
    }

    /**
     * Create a new user (Admin only).
     */
    public function store(StoreUserRequest $request): JsonResponse
    {
        $this->authorize('create', User::class);

        $user = User::query()->create($request->validated());

        return $this->successResponse(
            new UserResource($user),
            'User created successfully.',
            201
        );
    }

    /**
     * Show a user (Admin only or self).
     */
    public function show(User $user): JsonResponse
    {
        $this->authorize('view', $user);

        return $this->successResponse(
            new UserResource($user),
            'User retrieved successfully.'
        );
    }

    /**
     * Update a user (Admin only).
     */
    public function update(UpdateUserRequest $request, User $user): JsonResponse
    {
        $this->authorize('update', $user);

        $user->update($request->validated());

        return $this->successResponse(
            new UserResource($user->fresh()),
            'User updated successfully.'
        );
    }

    /**
     * Delete a user (Admin only).
     */
    public function destroy(User $user): JsonResponse
    {
        $this->authorize('delete', $user);

        $user->delete();

        return $this->successResponse(null, 'User deleted successfully.');
    }
}
