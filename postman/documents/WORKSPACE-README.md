# Project Management System — API Workspace

Welcome to the Postman workspace for the **Project Management System** REST API built with **Laravel 13**, **MySQL**, and **Laravel Sanctum**.

## Quick Start

1. Select the **Local Development** environment in Postman (`base_url = http://127.0.0.1:8000`).
2. Ensure MySQL (`3306`) and Laravel (`http://127.0.0.1:8000`) are running:
   ```powershell
   C:\xampp\php\php.exe artisan serve --host=127.0.0.1 --port=8000
   ```
3. Run **Authentication → Login** (`POST /api/login`). The post-response script automatically saves `data.token` into `{{token}}`.
4. All protected requests automatically send `Authorization: Bearer {{token}}`.

## Default Seeded Accounts

Password for all development accounts: `password123`

| Role | Name | Email | Scope |
| --- | --- | --- | --- |
| `admin` | System Admin | `admin@example.com` | System-wide users, projects, tasks, dashboard |
| `project_manager` | Sarah Jenkins | `manager@example.com` | Own projects, developer assignments, tasks, dashboard |
| `developer` | Alex Rivera | `dev1@example.com` | Assigned projects, assigned tasks, comments |
| `developer` | Priya Nair | `dev2@example.com` | Assigned projects, assigned tasks, comments |
| `developer` | Liam Chen | `dev3@example.com` | Assigned projects, assigned tasks, comments |
