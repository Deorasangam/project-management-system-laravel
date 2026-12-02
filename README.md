# Project Management System — Laravel REST API

A complete, role-based Project Management System REST API built with **Laravel 13**, **MySQL**, and **Laravel Sanctum**. The system enforces strict backend authorization, project/task business rules, database transactions, eager loading, database-level search/filtering/pagination, and aggregated dashboard analytics.

---

## 1. Technology Stack

- **Framework:** Laravel 13 (compatible newer version of Laravel 10+)
- **Language:** PHP 8.3+
- **Database:** MySQL (InnoDB with foreign keys, composite indexes, and unique constraints)
- **Authentication:** Laravel Sanctum (Bearer Token API authentication)
- **API Testing:** Postman Collection v2.1 & PHPUnit Feature/Unit Tests

---

## 2. Features

- **Token-Based Authentication:** Secure login, profile retrieval, and token revocation on logout via Laravel Sanctum.
- **Role-Based Access Control (RBAC):** Strictly enforced backend permissions using Middleware (`role`) and Laravel Policies (`UserPolicy`, `ProjectPolicy`, `TaskPolicy`) for three roles: `admin`, `project_manager`, and `developer`.
- **Project Management:** Full CRUD, manager ownership isolation, developer member assignment with role & duplicate validation, and transaction safety.
- **Task Management & Business Rules:**
  - Tasks must belong to an existing project and be assigned only to a developer who is a member of that project.
  - Task due dates must fall within the parent project's `start_date` and `end_date`.
  - Developers cannot transition directly from `todo` to `completed` (must pass through `in_progress`).
  - Only Admins and owning Project Managers can reopen a `completed` task or delete tasks.
- **Task Comments:** Commenting restricted to users authorized to view/access the task.
- **Search, Filters & Pagination:** Database-level title search plus filters by `project_id`, `assigned_to`/`developer_id`, `status`, and `priority` with Laravel pagination metadata.
- **Role-Scoped Dashboard Analytics:** Total projects, total tasks, completed tasks, pending tasks, overdue tasks, and project-wise completion percentages (zero-task projects return `0%`).

---

## 3. Installation Instructions

### Prerequisites
- PHP >= 8.2 (tested with PHP 8.3)
- Composer
- MySQL 8.0+ / MariaDB 10.6+

### Steps

```bash
# 1. Clone the repository
git clone <your-repository-url> project-management-system
cd project-management-system

# 2. Install PHP dependencies
composer install

# 3. Copy environment file and generate application key
cp .env.example .env
php artisan key:generate
```

---

## 4. Environment Configuration

Update `.env` with your MySQL credentials:

```env
APP_NAME="Project Management System"
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=pms_laravel
DB_USERNAME=root
DB_PASSWORD=
```

---

## 5. Database Setup, Migrations & Seeders

Create the MySQL databases (application + automated test database):

```sql
CREATE DATABASE IF NOT EXISTS pms_laravel CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS pms_laravel_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Run migrations and seed sample data:

```bash
# Run migrations
php artisan migrate

# Seed development data (users, projects, memberships, tasks, comments)
php artisan db:seed

# Or reset and seed in one command
php artisan migrate:fresh --seed
```

Start the local development server:

```bash
php artisan serve
```

The API will be available at `http://127.0.0.1:8000/api`.

---

## 6. Default Development Login Credentials

All seeded accounts use the development password: `password123`

| Role | Name | Email | Password |
| --- | --- | --- | --- |
| `admin` | System Admin | `admin@example.com` | `password123` |
| `project_manager` | Sarah Jenkins | `manager@example.com` | `password123` |
| `developer` | Alex Rivera | `dev1@example.com` | `password123` |
| `developer` | Priya Nair | `dev2@example.com` | `password123` |
| `developer` | Liam Chen | `dev3@example.com` | `password123` |

> **Security Note:** Change all credentials before any non-local deployment.

---

## 7. Sanctum Authentication Instructions

1. Send a `POST /api/login` request with `email` and `password`.
2. Copy the `data.token` value from the JSON response.
3. Include it in subsequent protected API requests using the headers:
   ```http
   Accept: application/json
   Authorization: Bearer <your-token>
   ```
4. To revoke the active token, send `POST /api/logout` with the Bearer token.

---

## 8. User Roles & Permissions

| Capability | Admin | Project Manager | Developer |
| --- | --- | --- | --- |
| Manage users (`/api/users`) | Yes | No | No |
| Create projects | Yes | Yes | No |
| View projects | All | Own created projects | Assigned projects only |
| Update / delete projects | All | Own created projects | No |
| Assign developers to projects | All | Own created projects | No |
| Create / delete tasks | Yes | Own projects only | No |
| View / update tasks | All | Own projects only | Assigned tasks only |
| Reopen completed tasks | Yes | Own projects only | No |
| Add comments to accessible tasks | Yes | Own projects only | Assigned tasks only |
| Dashboard metrics | System-wide | Own projects/tasks | Assigned projects/tasks |

---

## 9. Business Rules

1. **Project Dates:** `start_date` and `end_date` must be valid dates, and `end_date` cannot be before `start_date`.
2. **Project Membership:** Only users with the `developer` role can be assigned to `project_members`. Duplicate memberships are rejected (`422`).
3. **Valid Project & Member Assignment:** Every task must reference an existing project and be assigned to a `developer` who is already a member of that project (`422`).
4. **Task Due Date:** `due_date` must fall inclusively between the project's `start_date` and `end_date` (`422`).
5. **Status & Priority Values:**
   - Statuses: `todo`, `in_progress`, `completed`
   - Priorities: `low`, `medium`, `high`
6. **Developer Status Transition:** Developers cannot jump directly from `todo` to `completed` (`422`); they must move `todo` -> `in_progress` -> `completed`.
7. **Reopening Completed Tasks:** Only `admin` or the owning `project_manager` can reopen a `completed` task (`403` for developers).
8. **Task Deletion:** Developers cannot delete tasks (`403`).
9. **Dashboard Completion Formula:**
   $$\text{Completion Percentage} = \left(\frac{\text{Completed Tasks}}{\text{Total Tasks}}\right) \times 100$$
   Projects with zero tasks return `0%`.

---

## 10. API Endpoint Documentation

### Authentication

| Method | Endpoint | Auth | Purpose |
| --- | --- | --- | --- |
| `POST` | `/api/login` | Public | Authenticate user & return Sanctum token |
| `POST` | `/api/logout` | Bearer | Revoke current Sanctum token |
| `GET` | `/api/me` | Bearer | Get authenticated user profile |

### User Management (Admin Only) & Developer Lookup

| Method | Endpoint | Auth | Purpose |
| --- | --- | --- | --- |
| `GET` | `/api/users` | Admin | List users (paginated) |
| `POST` | `/api/users` | Admin | Create a user |
| `GET` | `/api/users/{id}` | Admin | View user details |
| `PUT` | `/api/users/{id}` | Admin | Update user details/role |
| `DELETE` | `/api/users/{id}` | Admin | Delete user |
| `GET` | `/api/developers` | Admin / PM | List developer accounts for assignment |

### Project Management

| Method | Endpoint | Auth | Purpose |
| --- | --- | --- | --- |
| `GET` | `/api/projects` | Bearer | List role-scoped projects |
| `POST` | `/api/projects` | Admin / PM | Create project |
| `GET` | `/api/projects/{id}` | Bearer | View project details & tasks |
| `PUT` | `/api/projects/{id}` | Admin / Owner PM | Update project |
| `DELETE` | `/api/projects/{id}` | Admin / Owner PM | Delete project |
| `POST` | `/api/projects/{id}/members` | Admin / Owner PM | Assign developers (`user_id` or `user_ids`) |

### Task Management & Comments

| Method | Endpoint | Auth | Purpose |
| --- | --- | --- | --- |
| `GET` | `/api/tasks` | Bearer | Search, filter & paginate tasks |
| `POST` | `/api/tasks` | Admin / Owner PM | Create task |
| `GET` | `/api/tasks/{id}` | Bearer | View single task with comments |
| `PUT` | `/api/tasks/{id}` | Admin / Owner PM / Assignee | Update task |
| `PATCH` | `/api/tasks/{id}/status` | Admin / Owner PM / Assignee | Update task status |
| `DELETE` | `/api/tasks/{id}` | Admin / Owner PM | Delete task |
| `POST` | `/api/tasks/{id}/comments` | Authorized user | Add comment to task |

**Supported Query Parameters for `GET /api/tasks`:**
- `search` — Case-insensitive database `LIKE` search on `title`
- `project_id` (or `project`) — Filter by project ID
- `assigned_to` (or `developer_id` / `developer`) — Filter by developer ID
- `status` — `todo`, `in_progress`, `completed`
- `priority` — `low`, `medium`, `high`
- `per_page` & `page` — Pagination controls

### Dashboard

| Method | Endpoint | Auth | Purpose |
| --- | --- | --- | --- |
| `GET` | `/api/dashboard` | Bearer | Role-scoped project & task statistics |

---

## 11. Sample Requests & JSON Responses

### Login (`POST /api/login`)

Request:
```json
{
  "email": "manager@example.com",
  "password": "password123"
}
```

Success Response (`200 OK`):
```json
{
  "success": true,
  "message": "Login successful.",
  "data": {
    "token": "1|xYzAbCdEfGhIjKlMnOpQrStUvWxYz",
    "token_type": "Bearer",
    "user": {
      "id": 2,
      "name": "Sarah Jenkins",
      "email": "manager@example.com",
      "role": "project_manager",
      "created_at": "2026-12-02T05:20:00.000000Z",
      "updated_at": "2026-12-02T05:20:00.000000Z"
    }
  }
}
```

### Create Task (`POST /api/tasks`)

Request:
```json
{
  "title": "Implement Rate Limiting",
  "description": "Add API throttling to login endpoint.",
  "project_id": 1,
  "assigned_to": 3,
  "priority": "high",
  "status": "todo",
  "due_date": "2026-12-15"
}
```

Success Response (`201 Created`):
```json
{
  "success": true,
  "message": "Task created successfully.",
  "data": {
    "id": 6,
    "title": "Implement Rate Limiting",
    "description": "Add API throttling to login endpoint.",
    "project_id": 1,
    "assigned_to": 3,
    "priority": "high",
    "status": "todo",
    "due_date": "2026-12-15",
    "created_at": "2026-12-02T05:25:00.000000Z",
    "updated_at": "2026-12-02T05:25:00.000000Z"
  }
}
```

Validation Error Response (`422 Unprocessable Entity`):
```json
{
  "success": false,
  "message": "Developers cannot move a task directly from todo to completed. Transition to in_progress first.",
  "errors": {
    "status": [
      "Developers cannot move a task directly from todo to completed. Transition to in_progress first."
    ]
  }
}
```

### Dashboard (`GET /api/dashboard`)

Success Response (`200 OK`):
```json
{
  "success": true,
  "message": "Dashboard statistics retrieved successfully.",
  "data": {
    "total_projects": 3,
    "total_tasks": 5,
    "completed_tasks": 2,
    "pending_tasks": 3,
    "overdue_tasks": 1,
    "project_wise_completion": [
      {
        "project_id": 1,
        "project_name": "E-Commerce Platform Revamp",
        "total_tasks": 3,
        "completed_tasks": 1,
        "completion_percentage": 33.33
      },
      {
        "project_id": 2,
        "project_name": "Mobile Banking API",
        "total_tasks": 2,
        "completed_tasks": 1,
        "completion_percentage": 50
      },
      {
        "project_id": 3,
        "project_name": "Internal Analytics Portal",
        "total_tasks": 0,
        "completed_tasks": 0,
        "completion_percentage": 0
      }
    ]
  }
}
```

---

## 12. Automated Testing

Tests run against the dedicated MySQL test database (`pms_laravel_test` configured in `phpunit.xml`):

```bash
php artisan test
```

Test suites include:
- `tests/Unit/RelationshipTest.php` — Eloquent relationships across all models
- `tests/Feature/AuthTest.php` — Login, invalid credentials, validation, protected routes, Sanctum logout/token revocation
- `tests/Feature/UserManagementTest.php` — Admin user CRUD and non-admin restrictions
- `tests/Feature/ProjectTest.php` — Project creation, date validation, ownership isolation, developer visibility
- `tests/Feature/ProjectMemberTest.php` — Valid developer assignment, non-developer rejection, duplicate prevention, ownership authorization
- `tests/Feature/TaskTest.php` — Task validation, membership enforcement, due date bounds, developer access, deletion block, status transitions, reopening rules, search/filter/pagination
- `tests/Feature/TaskCommentTest.php` — Authorized commenting, unauthorized rejection, content validation
- `tests/Feature/DashboardTest.php` — Role-scoped metrics, overdue calculations, completion percentages, zero-task `0%` handling

---

## 13. Postman Collection & Workspace

Import [postman/Project_Management_System.postman_collection.json](postman/Project_Management_System.postman_collection.json) into Postman (or open the repository folder in Postman Local View, which automatically loads `postman/collections/`, `postman/environments/Local Development.environment.yaml`, `postman/documents/`, `postman/flows/`, and `postman/specs/`):
1. Ensure `base_url` is set to `http://127.0.0.1:8000` (default).
2. Run **Authentication -> Login**: a post-response script automatically saves `data.token` into `{{token}}`.
3. Run any endpoint in **Projects**, **Tasks**, **Task Comments**, **Dashboard**, or **Users**.
