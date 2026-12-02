(() => {
    const API_BASE = '/api';

    const state = {
        token: localStorage.getItem('pms_token') || '',
        user: JSON.parse(localStorage.getItem('pms_user') || 'null'),
        projects: [],
        developers: [],
        tasksPage: 1,
        tasksLastPage: 1,
        currentTasks: [],
    };

    const modals = {};

    document.addEventListener('DOMContentLoaded', () => {
        modals.project = new bootstrap.Modal(document.getElementById('projectModal'));
        modals.projectDetail = new bootstrap.Modal(document.getElementById('projectDetailModal'));
        modals.task = new bootstrap.Modal(document.getElementById('taskModal'));
        modals.taskDetail = new bootstrap.Modal(document.getElementById('taskDetailModal'));
        modals.user = new bootstrap.Modal(document.getElementById('userModal'));

        bindEvents();
        initializeSession();
    });

    function bindEvents() {
        document.getElementById('login-form').addEventListener('submit', handleLogin);
        document.getElementById('logout-btn').addEventListener('click', handleLogout);
        document.getElementById('global-alert-close').addEventListener('click', hideGlobalAlert);

        document.querySelectorAll('.demo-login-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                document.getElementById('login-email').value = btn.dataset.email;
                document.getElementById('login-password').value = 'password123';
            });
        });

        document.querySelectorAll('#main-nav-tabs .nav-link').forEach((tab) => {
            tab.addEventListener('click', () => switchSection(tab.dataset.section));
        });

        document.getElementById('refresh-dashboard-btn').addEventListener('click', loadDashboard);

        // Projects
        document.getElementById('open-create-project-btn').addEventListener('click', openCreateProjectModal);
        document.getElementById('project-form').addEventListener('submit', handleSaveProject);
        document.getElementById('assign-member-form').addEventListener('submit', handleAssignMember);

        // Tasks
        document.getElementById('open-create-task-btn').addEventListener('click', openCreateTaskModal);
        document.getElementById('task-form').addEventListener('submit', handleSaveTask);
        document.getElementById('task-filter-form').addEventListener('submit', (e) => {
            e.preventDefault();
            state.tasksPage = 1;
            loadTasks();
        });
        document.getElementById('tasks-prev-btn').addEventListener('click', () => {
            if (state.tasksPage > 1) {
                state.tasksPage--;
                loadTasks();
            }
        });
        document.getElementById('tasks-next-btn').addEventListener('click', () => {
            if (state.tasksPage < state.tasksLastPage) {
                state.tasksPage++;
                loadTasks();
            }
        });
        document.getElementById('comment-form').addEventListener('submit', handleAddComment);

        // Users
        document.getElementById('open-create-user-btn').addEventListener('click', () => {
            document.getElementById('user-form').reset();
            hideBoxError('user-form-error');
            modals.user.show();
        });
        document.getElementById('user-form').addEventListener('submit', handleCreateUser);
    }

    async function apiFetch(endpoint, options = {}) {
        const headers = {
            Accept: 'application/json',
            ...(options.body ? { 'Content-Type': 'application/json' } : {}),
            ...(state.token ? { Authorization: `Bearer ${state.token}` } : {}),
            ...(options.headers || {}),
        };

        const response = await fetch(`${API_BASE}${endpoint}`, {
            ...options,
            headers,
        });

        let payload = {};
        try {
            payload = await response.json();
        } catch {
            payload = { success: false, message: 'Invalid server response.' };
        }

        if (response.status === 401 && endpoint !== '/login') {
            clearSession();
            showLoginView();
            throw new Error(payload.message || 'Session expired. Please sign in again.');
        }

        if (!response.ok) {
            const detail = formatApiErrors(payload);
            const err = new Error(detail);
            err.status = response.status;
            err.payload = payload;
            throw err;
        }

        return payload;
    }

    function formatApiErrors(payload) {
        if (payload && payload.errors) {
            const messages = Object.values(payload.errors).flat();
            if (messages.length > 0) {
                return messages.join(' ');
            }
        }
        return (payload && payload.message) ? payload.message : 'Request failed.';
    }

    async function initializeSession() {
        if (!state.token) {
            showLoginView();
            return;
        }

        try {
            const res = await apiFetch('/me');
            state.user = res.data;
            localStorage.setItem('pms_user', JSON.stringify(state.user));
            await enterApp();
        } catch {
            clearSession();
            showLoginView();
        }
    }

    async function handleLogin(e) {
        e.preventDefault();
        hideBoxError('login-alert');

        const email = document.getElementById('login-email').value.trim();
        const password = document.getElementById('login-password').value;
        const btn = document.getElementById('login-submit-btn');

        btn.disabled = true;
        btn.textContent = 'Signing in...';

        try {
            const res = await apiFetch('/login', {
                method: 'POST',
                body: JSON.stringify({ email, password }),
            });

            state.token = res.data.token;
            state.user = res.data.user;
            localStorage.setItem('pms_token', state.token);
            localStorage.setItem('pms_user', JSON.stringify(state.user));

            await enterApp();
        } catch (err) {
            showBoxError('login-alert', err.message);
        } finally {
            btn.disabled = false;
            btn.textContent = 'Sign In';
        }
    }

    async function handleLogout() {
        try {
            await apiFetch('/logout', { method: 'POST' });
        } catch {
            // Ignore logout transport errors and clear local session
        }
        clearSession();
        showLoginView();
    }

    function clearSession() {
        state.token = '';
        state.user = null;
        state.projects = [];
        state.developers = [];
        localStorage.removeItem('pms_token');
        localStorage.removeItem('pms_user');
    }

    function showLoginView() {
        document.getElementById('login-view').classList.remove('d-none');
        document.getElementById('app-view').classList.add('d-none');
    }

    async function enterApp() {
        document.getElementById('login-view').classList.add('d-none');
        document.getElementById('app-view').classList.remove('d-none');

        document.getElementById('current-user-name').textContent = state.user.name;
        document.getElementById('current-user-role').textContent = state.user.role.replace('_', ' ');

        const isManagerOrAdmin = state.user.role === 'admin' || state.user.role === 'project_manager';
        const isAdmin = state.user.role === 'admin';

        document.getElementById('open-create-project-btn').classList.toggle('d-none', !isManagerOrAdmin);
        document.getElementById('open-create-task-btn').classList.toggle('d-none', !isManagerOrAdmin);
        document.getElementById('nav-users-item').classList.toggle('d-none', !isAdmin);

        switchSection('overview-section');
        await Promise.all([
            loadDashboard(),
            loadProjects(),
            isManagerOrAdmin ? loadDevelopers() : Promise.resolve(),
        ]);
        await loadTasks();

        if (isAdmin) {
            await loadUsers();
        }
    }

    function switchSection(sectionId) {
        document.querySelectorAll('.app-section').forEach((sec) => {
            sec.classList.toggle('d-none', sec.id !== sectionId);
        });

        document.querySelectorAll('#main-nav-tabs .nav-link').forEach((tab) => {
            tab.classList.toggle('active', tab.dataset.section === sectionId);
        });
    }

    async function loadDashboard() {
        try {
            const res = await apiFetch('/dashboard');
            const stats = res.data;

            document.getElementById('stat-total-projects').textContent = stats.total_projects;
            document.getElementById('stat-total-tasks').textContent = stats.total_tasks;
            document.getElementById('stat-completed-tasks').textContent = stats.completed_tasks;
            document.getElementById('stat-pending-tasks').textContent = stats.pending_tasks;
            document.getElementById('stat-overdue-tasks').textContent = stats.overdue_tasks;

            const tbody = document.getElementById('dashboard-projects-tbody');
            const items = stats.project_wise_completion || [];

            if (items.length === 0) {
                tbody.innerHTML = '<tr><td colspan="3" class="text-center text-muted py-4">No projects available.</td></tr>';
                return;
            }

            tbody.innerHTML = items.map((item) => {
                const pct = Number(item.completion_percentage || 0);
                const barClass = pct === 100 ? 'bg-success' : (pct >= 50 ? 'bg-info' : 'bg-primary');

                return `
                    <tr>
                        <td class="fw-semibold">${escapeHtml(item.project_name)}</td>
                        <td>${item.completed_tasks} / ${item.total_tasks}</td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <div class="progress flex-grow-1">
                                    <div class="progress-bar ${barClass}" role="progressbar" style="width: ${pct}%;" aria-valuenow="${pct}" aria-valuemin="0" aria-valuemax="100">
                                        ${pct}%
                                    </div>
                                </div>
                            </div>
                        </td>
                    </tr>
                `;
            }).join('');
        } catch (err) {
            showGlobalAlert(err.message, 'danger');
        }
    }

    async function loadDevelopers() {
        try {
            const res = await apiFetch('/developers');
            state.developers = res.data || [];
            populateDeveloperSelects();
        } catch {
            state.developers = [];
        }
    }

    function populateDeveloperSelects() {
        const filterSelect = document.getElementById('filter-developer');
        const assignSelect = document.getElementById('assign-developer-select');
        const taskAssignSelect = document.getElementById('task-assigned-to');

        const optionsHtml = state.developers.map((dev) =>
            `<option value="${dev.id}">${escapeHtml(dev.name)} (${escapeHtml(dev.email)})</option>`
        ).join('');

        filterSelect.innerHTML = `<option value="">All Developers</option>${optionsHtml}`;
        assignSelect.innerHTML = optionsHtml || '<option value="">No developers found</option>';
        taskAssignSelect.innerHTML = optionsHtml || '<option value="">No developers found</option>';
    }

    async function loadProjects() {
        try {
            const res = await apiFetch('/projects?per_page=100');
            state.projects = res.data || [];
            renderProjectsTable();
            populateProjectSelects();
        } catch (err) {
            showGlobalAlert(err.message, 'danger');
        }
    }

    function populateProjectSelects() {
        const filterProject = document.getElementById('filter-project');
        const taskProject = document.getElementById('task-project-id');

        const optionsHtml = state.projects.map((proj) =>
            `<option value="${proj.id}">${escapeHtml(proj.name)}</option>`
        ).join('');

        filterProject.innerHTML = `<option value="">All Projects</option>${optionsHtml}`;
        taskProject.innerHTML = optionsHtml || '<option value="">No projects available</option>';
    }

    function renderProjectsTable() {
        const tbody = document.getElementById('projects-tbody');
        if (state.projects.length === 0) {
            tbody.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-4">No projects found.</td></tr>';
            return;
        }

        const canManageProject = (proj) =>
            state.user.role === 'admin' || (state.user.role === 'project_manager' && proj.created_by === state.user.id);

        tbody.innerHTML = state.projects.map((proj) => {
            const ownerName = proj.creator ? proj.creator.name : `User #${proj.created_by}`;
            const membersCount = proj.members_count ?? (proj.members ? proj.members.length : 0);
            const tasksCount = proj.tasks_count ?? 0;

            return `
                <tr>
                    <td>#${proj.id}</td>
                    <td>
                        <div class="fw-semibold">${escapeHtml(proj.name)}</div>
                        <div class="text-muted small text-truncate" style="max-width: 260px;">${escapeHtml(proj.description || '')}</div>
                    </td>
                    <td class="small">${escapeHtml(proj.start_date)} to ${escapeHtml(proj.end_date)}</td>
                    <td class="small">${escapeHtml(ownerName)}</td>
                    <td><span class="badge bg-secondary">${membersCount}</span></td>
                    <td><span class="badge bg-primary">${tasksCount}</span></td>
                    <td class="text-end">
                        <div class="btn-group btn-group-sm">
                            <button type="button" class="btn btn-outline-primary view-project-btn" data-id="${proj.id}">Details</button>
                            ${canManageProject(proj) ? `
                                <button type="button" class="btn btn-outline-secondary edit-project-btn" data-id="${proj.id}">Edit</button>
                                <button type="button" class="btn btn-outline-danger delete-project-btn" data-id="${proj.id}">Delete</button>
                            ` : ''}
                        </div>
                    </td>
                </tr>
            `;
        }).join('');

        tbody.querySelectorAll('.view-project-btn').forEach((btn) => {
            btn.addEventListener('click', () => openProjectDetailModal(Number(btn.dataset.id)));
        });
        tbody.querySelectorAll('.edit-project-btn').forEach((btn) => {
            btn.addEventListener('click', () => openEditProjectModal(Number(btn.dataset.id)));
        });
        tbody.querySelectorAll('.delete-project-btn').forEach((btn) => {
            btn.addEventListener('click', () => handleDeleteProject(Number(btn.dataset.id)));
        });
    }

    function openCreateProjectModal() {
        document.getElementById('project-form').reset();
        document.getElementById('project-id').value = '';
        document.getElementById('projectModalLabel').textContent = 'Create New Project';
        hideBoxError('project-form-error');
        modals.project.show();
    }

    function openEditProjectModal(projectId) {
        const proj = state.projects.find((p) => p.id === projectId);
        if (!proj) return;

        document.getElementById('project-id').value = proj.id;
        document.getElementById('project-name').value = proj.name;
        document.getElementById('project-description').value = proj.description || '';
        document.getElementById('project-start-date').value = proj.start_date;
        document.getElementById('project-end-date').value = proj.end_date;
        document.getElementById('projectModalLabel').textContent = `Edit Project #${proj.id}`;
        hideBoxError('project-form-error');
        modals.project.show();
    }

    async function handleSaveProject(e) {
        e.preventDefault();
        hideBoxError('project-form-error');

        const id = document.getElementById('project-id').value;
        const body = {
            name: document.getElementById('project-name').value.trim(),
            description: document.getElementById('project-description').value.trim() || null,
            start_date: document.getElementById('project-start-date').value,
            end_date: document.getElementById('project-end-date').value,
        };

        try {
            const res = await apiFetch(id ? `/projects/${id}` : '/projects', {
                method: id ? 'PUT' : 'POST',
                body: JSON.stringify(body),
            });

            modals.project.hide();
            showGlobalAlert(res.message, 'success');
            await Promise.all([loadProjects(), loadDashboard()]);
        } catch (err) {
            showBoxError('project-form-error', err.message);
        }
    }

    async function handleDeleteProject(projectId) {
        if (!confirm(`Delete project #${projectId}? This will also delete its tasks.`)) return;

        try {
            const res = await apiFetch(`/projects/${projectId}`, { method: 'DELETE' });
            showGlobalAlert(res.message, 'success');
            await Promise.all([loadProjects(), loadTasks(), loadDashboard()]);
        } catch (err) {
            showGlobalAlert(err.message, 'danger');
        }
    }

    async function openProjectDetailModal(projectId) {
        hideBoxError('assign-member-error');
        try {
            const res = await apiFetch(`/projects/${projectId}`);
            const proj = res.data;

            document.getElementById('project-detail-title').textContent = proj.name;
            document.getElementById('project-detail-description').textContent = proj.description || 'No description provided.';
            document.getElementById('project-detail-owner').textContent = proj.creator ? proj.creator.name : `User #${proj.created_by}`;
            document.getElementById('project-detail-start').textContent = proj.start_date;
            document.getElementById('project-detail-end').textContent = proj.end_date;

            const membersEl = document.getElementById('project-detail-members');
            const members = proj.members || [];
            membersEl.innerHTML = members.length
                ? members.map((m) => `<span class="badge bg-info text-dark">${escapeHtml(m.name)} (${escapeHtml(m.email)})</span>`).join('')
                : '<span class="text-muted small">No developers assigned yet.</span>';

            const canAssign = state.user.role === 'admin' || (state.user.role === 'project_manager' && proj.created_by === state.user.id);
            document.getElementById('assign-member-box').classList.toggle('d-none', !canAssign);
            document.getElementById('assign-project-id').value = proj.id;

            const tasksEl = document.getElementById('project-detail-tasks');
            const tasks = proj.tasks || [];
            tasksEl.innerHTML = tasks.length
                ? tasks.map((t) => `
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <span>${escapeHtml(t.title)}</span>
                        <span class="badge ${statusBadgeClass(t.status)}">${escapeHtml(t.status)}</span>
                    </li>
                `).join('')
                : '<li class="list-group-item text-muted">No tasks found for this project.</li>';

            modals.projectDetail.show();
        } catch (err) {
            showGlobalAlert(err.message, 'danger');
        }
    }

    async function handleAssignMember(e) {
        e.preventDefault();
        hideBoxError('assign-member-error');

        const projectId = Number(document.getElementById('assign-project-id').value);
        const userId = Number(document.getElementById('assign-developer-select').value);

        try {
            const res = await apiFetch(`/projects/${projectId}/members`, {
                method: 'POST',
                body: JSON.stringify({ user_id: userId }),
            });
            showGlobalAlert(res.message, 'success');
            await openProjectDetailModal(projectId);
            await loadProjects();
        } catch (err) {
            showBoxError('assign-member-error', err.message);
        }
    }

    async function loadTasks() {
        const params = new URLSearchParams();
        params.set('page', String(state.tasksPage));
        params.set('per_page', '10');

        const search = document.getElementById('filter-search').value.trim();
        const projectId = document.getElementById('filter-project').value;
        const devId = document.getElementById('filter-developer').value;
        const status = document.getElementById('filter-status').value;
        const priority = document.getElementById('filter-priority').value;

        if (search) params.set('search', search);
        if (projectId) params.set('project_id', projectId);
        if (devId) params.set('assigned_to', devId);
        if (status) params.set('status', status);
        if (priority) params.set('priority', priority);

        try {
            const res = await apiFetch(`/tasks?${params.toString()}`);
            state.currentTasks = res.data || [];
            state.tasksLastPage = res.meta?.last_page || 1;
            renderTasksTable(res.meta);
        } catch (err) {
            showGlobalAlert(err.message, 'danger');
        }
    }

    function renderTasksTable(meta = {}) {
        const tbody = document.getElementById('tasks-tbody');
        const info = document.getElementById('tasks-pagination-info');
        info.textContent = `Page ${meta.current_page || 1} of ${meta.last_page || 1} (${meta.total || 0} total tasks)`;

        document.getElementById('tasks-prev-btn').disabled = (meta.current_page || 1) <= 1;
        document.getElementById('tasks-next-btn').disabled = (meta.current_page || 1) >= (meta.last_page || 1);

        if (state.currentTasks.length === 0) {
            tbody.innerHTML = '<tr><td colspan="8" class="text-center text-muted py-4">No matching tasks found.</td></tr>';
            return;
        }

        const isManagerOrAdmin = state.user.role === 'admin' || state.user.role === 'project_manager';

        tbody.innerHTML = state.currentTasks.map((task) => {
            const projectName = task.project ? task.project.name : `Project #${task.project_id}`;
            const assigneeName = task.assigned_developer ? task.assigned_developer.name : `User #${task.assigned_to}`;

            return `
                <tr>
                    <td>#${task.id}</td>
                    <td>
                        <div class="fw-semibold">${escapeHtml(task.title)}</div>
                        <small class="text-muted">${task.comments_count ?? 0} comments</small>
                    </td>
                    <td class="small">${escapeHtml(projectName)}</td>
                    <td class="small">${escapeHtml(assigneeName)}</td>
                    <td><span class="badge ${priorityBadgeClass(task.priority)}">${escapeHtml(task.priority)}</span></td>
                    <td>
                        <select class="form-select form-select-sm task-status-select" data-id="${task.id}" style="min-width: 130px;">
                            <option value="todo" ${task.status === 'todo' ? 'selected' : ''}>todo</option>
                            <option value="in_progress" ${task.status === 'in_progress' ? 'selected' : ''}>in_progress</option>
                            <option value="completed" ${task.status === 'completed' ? 'selected' : ''}>completed</option>
                        </select>
                    </td>
                    <td class="small">${escapeHtml(task.due_date)}</td>
                    <td class="text-end">
                        <div class="btn-group btn-group-sm">
                            <button type="button" class="btn btn-outline-primary view-task-btn" data-id="${task.id}">Comments</button>
                            <button type="button" class="btn btn-outline-secondary edit-task-btn" data-id="${task.id}">Edit</button>
                            ${isManagerOrAdmin ? `<button type="button" class="btn btn-outline-danger delete-task-btn" data-id="${task.id}">Delete</button>` : ''}
                        </div>
                    </td>
                </tr>
            `;
        }).join('');

        tbody.querySelectorAll('.task-status-select').forEach((sel) => {
            sel.addEventListener('change', () => handleQuickStatusChange(Number(sel.dataset.id), sel.value));
        });
        tbody.querySelectorAll('.view-task-btn').forEach((btn) => {
            btn.addEventListener('click', () => openTaskDetailModal(Number(btn.dataset.id)));
        });
        tbody.querySelectorAll('.edit-task-btn').forEach((btn) => {
            btn.addEventListener('click', () => openEditTaskModal(Number(btn.dataset.id)));
        });
        tbody.querySelectorAll('.delete-task-btn').forEach((btn) => {
            btn.addEventListener('click', () => handleDeleteTask(Number(btn.dataset.id)));
        });
    }

    function openCreateTaskModal() {
        document.getElementById('task-form').reset();
        document.getElementById('task-id').value = '';
        document.getElementById('taskModalLabel').textContent = 'Create New Task';
        document.getElementById('task-project-id').disabled = false;
        document.getElementById('task-assigned-to').disabled = false;
        hideBoxError('task-form-error');
        modals.task.show();
    }

    function openEditTaskModal(taskId) {
        const task = state.currentTasks.find((t) => t.id === taskId);
        if (!task) return;

        const isDeveloper = state.user.role === 'developer';

        document.getElementById('task-id').value = task.id;
        document.getElementById('task-title').value = task.title;
        document.getElementById('task-description').value = task.description || '';
        document.getElementById('task-project-id').value = task.project_id;
        document.getElementById('task-assigned-to').value = task.assigned_to;
        document.getElementById('task-priority').value = task.priority;
        document.getElementById('task-status').value = task.status;
        document.getElementById('task-due-date').value = task.due_date;

        document.getElementById('task-project-id').disabled = isDeveloper;
        document.getElementById('task-assigned-to').disabled = isDeveloper;
        document.getElementById('taskModalLabel').textContent = `Edit Task #${task.id}`;
        hideBoxError('task-form-error');
        modals.task.show();
    }

    async function handleSaveTask(e) {
        e.preventDefault();
        hideBoxError('task-form-error');

        const id = document.getElementById('task-id').value;
        const isDeveloper = state.user.role === 'developer';

        const body = {
            title: document.getElementById('task-title').value.trim(),
            description: document.getElementById('task-description').value.trim() || null,
            priority: document.getElementById('task-priority').value,
            status: document.getElementById('task-status').value,
            due_date: document.getElementById('task-due-date').value,
        };

        if (!isDeveloper) {
            body.project_id = Number(document.getElementById('task-project-id').value);
            body.assigned_to = Number(document.getElementById('task-assigned-to').value);
        }

        try {
            const res = await apiFetch(id ? `/tasks/${id}` : '/tasks', {
                method: id ? 'PUT' : 'POST',
                body: JSON.stringify(body),
            });

            modals.task.hide();
            showGlobalAlert(res.message, 'success');
            await Promise.all([loadTasks(), loadDashboard(), loadProjects()]);
        } catch (err) {
            showBoxError('task-form-error', err.message);
        }
    }

    async function handleQuickStatusChange(taskId, newStatus) {
        try {
            const res = await apiFetch(`/tasks/${taskId}/status`, {
                method: 'PATCH',
                body: JSON.stringify({ status: newStatus }),
            });
            showGlobalAlert(res.message, 'success');
            await Promise.all([loadTasks(), loadDashboard()]);
        } catch (err) {
            showGlobalAlert(err.message, 'danger');
            await loadTasks();
        }
    }

    async function handleDeleteTask(taskId) {
        if (!confirm(`Delete task #${taskId}?`)) return;

        try {
            const res = await apiFetch(`/tasks/${taskId}`, { method: 'DELETE' });
            showGlobalAlert(res.message, 'success');
            await Promise.all([loadTasks(), loadDashboard(), loadProjects()]);
        } catch (err) {
            showGlobalAlert(err.message, 'danger');
        }
    }

    async function openTaskDetailModal(taskId) {
        hideBoxError('comment-form-error');
        try {
            const res = await apiFetch(`/tasks/${taskId}`);
            const task = res.data;

            document.getElementById('task-detail-title').textContent = task.title;
            document.getElementById('task-detail-description').textContent = task.description || 'No description provided.';
            document.getElementById('task-detail-project').textContent = task.project ? task.project.name : `#${task.project_id}`;
            document.getElementById('task-detail-assignee').textContent = task.assigned_developer ? task.assigned_developer.name : `#${task.assigned_to}`;
            document.getElementById('task-detail-priority').textContent = task.priority;
            document.getElementById('task-detail-due').textContent = task.due_date;
            document.getElementById('comment-task-id').value = task.id;
            document.getElementById('comment-input').value = '';

            const commentsEl = document.getElementById('task-comments-list');
            const comments = task.comments || [];
            commentsEl.innerHTML = comments.length
                ? comments.map((c) => `
                    <div class="comment-item">
                        <div class="d-flex justify-content-between small mb-1">
                            <strong>${escapeHtml(c.user ? c.user.name : `User #${c.user_id}`)}</strong>
                            <span class="text-muted">${escapeHtml((c.created_at || '').slice(0, 10))}</span>
                        </div>
                        <div class="small">${escapeHtml(c.comment)}</div>
                    </div>
                `).join('')
                : '<p class="text-muted small">No comments yet.</p>';

            modals.taskDetail.show();
        } catch (err) {
            showGlobalAlert(err.message, 'danger');
        }
    }

    async function handleAddComment(e) {
        e.preventDefault();
        hideBoxError('comment-form-error');

        const taskId = Number(document.getElementById('comment-task-id').value);
        const comment = document.getElementById('comment-input').value.trim();

        try {
            await apiFetch(`/tasks/${taskId}/comments`, {
                method: 'POST',
                body: JSON.stringify({ comment }),
            });
            await openTaskDetailModal(taskId);
            await loadTasks();
        } catch (err) {
            showBoxError('comment-form-error', err.message);
        }
    }

    async function loadUsers() {
        try {
            const res = await apiFetch('/users?per_page=100');
            const users = res.data || [];
            const tbody = document.getElementById('users-tbody');

            if (users.length === 0) {
                tbody.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-4">No users found.</td></tr>';
                return;
            }

            tbody.innerHTML = users.map((u) => `
                <tr>
                    <td>#${u.id}</td>
                    <td class="fw-semibold">${escapeHtml(u.name)}</td>
                    <td>${escapeHtml(u.email)}</td>
                    <td><span class="badge bg-dark">${escapeHtml(u.role)}</span></td>
                    <td class="text-end">
                        ${u.id !== state.user.id ? `<button type="button" class="btn btn-outline-danger btn-sm delete-user-btn" data-id="${u.id}">Delete</button>` : '<span class="text-muted small">Current user</span>'}
                    </td>
                </tr>
            `).join('');

            tbody.querySelectorAll('.delete-user-btn').forEach((btn) => {
                btn.addEventListener('click', () => handleDeleteUser(Number(btn.dataset.id)));
            });
        } catch (err) {
            showGlobalAlert(err.message, 'danger');
        }
    }

    async function handleCreateUser(e) {
        e.preventDefault();
        hideBoxError('user-form-error');

        const body = {
            name: document.getElementById('user-name').value.trim(),
            email: document.getElementById('user-email').value.trim(),
            password: document.getElementById('user-password').value,
            role: document.getElementById('user-role').value,
        };

        try {
            const res = await apiFetch('/users', {
                method: 'POST',
                body: JSON.stringify(body),
            });
            modals.user.hide();
            showGlobalAlert(res.message, 'success');
            await Promise.all([loadUsers(), loadDevelopers()]);
        } catch (err) {
            showBoxError('user-form-error', err.message);
        }
    }

    async function handleDeleteUser(userId) {
        if (!confirm(`Delete user #${userId}?`)) return;
        try {
            const res = await apiFetch(`/users/${userId}`, { method: 'DELETE' });
            showGlobalAlert(res.message, 'success');
            await Promise.all([loadUsers(), loadDevelopers()]);
        } catch (err) {
            showGlobalAlert(err.message, 'danger');
        }
    }

    function statusBadgeClass(status) {
        if (status === 'completed') return 'bg-success';
        if (status === 'in_progress') return 'bg-warning text-dark';
        return 'bg-secondary';
    }

    function priorityBadgeClass(priority) {
        if (priority === 'high') return 'bg-danger';
        if (priority === 'medium') return 'bg-primary';
        return 'bg-secondary';
    }

    function showGlobalAlert(message, type = 'info') {
        const alertBox = document.getElementById('global-alert');
        alertBox.className = `alert alert-${type} alert-dismissible fade show`;
        document.getElementById('global-alert-message').textContent = message;
    }

    function hideGlobalAlert() {
        document.getElementById('global-alert').classList.add('d-none');
    }

    function showBoxError(elementId, message) {
        const box = document.getElementById(elementId);
        box.textContent = message;
        box.classList.remove('d-none');
    }

    function hideBoxError(elementId) {
        const box = document.getElementById(elementId);
        box.textContent = '';
        box.classList.add('d-none');
    }

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }
})();
