# API Endpoints, Roles & Business Rules

## Role Matrix

- **Admin (`admin`):** Full access to `/api/users`, `/api/projects`, `/api/tasks`, `/api/tasks/{id}/comments`, and system-wide `/api/dashboard`.
- **Project Manager (`project_manager`):** Can create projects and manage only projects they created (`created_by = user.id`), assign developers, manage tasks within their projects, reopen completed tasks, and view scoped `/api/dashboard`.
- **Developer (`developer`):** Can view only assigned projects and assigned tasks, update only their assigned tasks, add comments to accessible tasks, and view scoped `/api/dashboard`. Cannot create/delete projects, assign members, delete tasks, or reopen completed tasks.

## Enforced Business Rules

1. **Project Dates:** `end_date` cannot be before `start_date` (`422`).
2. **Developer Membership:** Only users with `role = developer` can be added via `POST /api/projects/{id}/members`. Duplicate assignments are rejected (`422`).
3. **Task Assignment:** `assigned_to` must be a `developer` who is already a member of `project_id` (`422`).
4. **Task Due Date:** `due_date` must fall inclusively between the project's `start_date` and `end_date` (`422`).
5. **Status Transitions (Developers):**
   - Cannot move directly from `todo` → `completed` (`422`); must transition `todo` → `in_progress` → `completed`.
   - Cannot reopen a `completed` task back to `in_progress` or `todo` (`403 Forbidden`).
6. **Dashboard Completion Percentage:**
   - Formula: `(completed_tasks / total_tasks) * 100`
   - Zero-task projects return `0%`.
