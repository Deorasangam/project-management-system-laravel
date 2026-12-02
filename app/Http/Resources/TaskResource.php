<?php

namespace App\Http\Resources;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TaskResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'project_id' => $this->project_id,
            'assigned_to' => $this->assigned_to,
            'priority' => $this->priority instanceof TaskPriority ? $this->priority->value : $this->priority,
            'status' => $this->status instanceof TaskStatus ? $this->status->value : $this->status,
            'due_date' => $this->due_date?->toDateString(),
            'project' => $this->whenLoaded('project', fn () => new ProjectResource($this->project)),
            'assigned_developer' => $this->whenLoaded('assignedDeveloper', fn () => new UserResource($this->assignedDeveloper)),
            'comments' => $this->whenLoaded('comments', fn () => TaskCommentResource::collection($this->comments)),
            'comments_count' => $this->whenCounted('comments'),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
