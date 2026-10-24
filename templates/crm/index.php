<!-- CRM Dashboard — 7-stage deals, visits, dormancy (not the old 5-stage funnel) -->
<div class="page-header mb-4">
    <div class="d-flex justify-content-between align-items-end flex-wrap gap-3">
        <div>
            <h1 class="page-title mb-1">CRM Dashboard</h1>
            <p class="page-subtitle mb-0">New business lives on deals. Repeat orders stay off the pipeline.</p>
        </div>
        <div class="d-flex gap-2 align-items-center flex-wrap">
            <a href="/crm/deals/new" class="btn btn-success px-3"><i class="bi bi-plus-circle me-1"></i>New enquiry</a>
            <a href="/crm/visits/new" class="btn btn-outline-success px-3"><i class="bi bi-geo-alt me-1"></i>Log visit</a>
            <a href="/crm/visits/overdue" class="btn btn-outline-danger px-3"><i class="bi bi-clock-history me-1"></i>Overdue follow-ups</a>
            <a href="/crm/dormancy" class="btn btn-outline-warning px-3"><i class="bi bi-thermometer-half me-1"></i>Dormant accounts</a>
            <a href="/crm/forecasts" class="btn btn-outline-primary px-3"><i class="bi bi-clipboard-data me-1"></i>Forecast</a>
            <a href="/crm/pipeline" class="btn btn-outline-primary px-3"><i class="bi bi-bar-chart me-1"></i>Pipeline</a>
            <?php if (in_array($user['role'] ?? '', ['admin', 'crm'], true)): ?>
            <a href="/crm/escalations" class="btn btn-outline-dark px-3"><i class="bi bi-exclamation-octagon me-1"></i>Escalation inbox</a>
            <?php endif; ?>
            <a href="/crm/deals" class="btn btn-primary px-3"><i class="bi bi-kanban me-1"></i>Deals</a>
            <a href="/crm/intake" class="btn btn-outline-warning px-3"><i class="bi bi-journal-richtext me-1"></i>Technical intake</a>
            <a href="/crm/technical-queue" class="btn btn-outline-secondary px-3"><i class="bi bi-tools me-1"></i>Technical queue</a>
            <a href="/crm/parties/new" class="btn btn-outline-success px-3"><i class="bi bi-plus-lg me-1"></i>Add company</a>
            <a href="/admin/parties" class="btn btn-outline-primary px-3"><i class="bi bi-person-circle me-1"></i>Parties</a>
        </div>
    </div>
</div>

<div id="error-container" class="error-message mb-3"></div>

<div class="d-flex flex-wrap gap-2 mb-3" id="dealStageSummary">
    <span class="text-muted small">Loading pipeline…</span>
</div>

<div class="card mb-3">
    <div class="card-body py-3">
        <label class="form-label small mb-1" for="accountSearchInput">Search contacts, competitors, and issues</label>
        <input type="search" class="form-control" id="accountSearchInput" placeholder="Type at least two characters…" autocomplete="off">
        <div class="list-group mt-2" id="accountSearchResults"></div>
    </div>
</div>

<div class="row g-3 mt-0">
    <div class="col-12">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <span>Recent activity</span>
                <div class="d-flex gap-2 align-items-center flex-wrap">
                    <div class="dropdown">
                        <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" id="btnActivityFilter"
                            data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-funnel me-1"></i>Filter
                        </button>
                        <div class="dropdown-menu p-3" style="min-width: 320px;" aria-labelledby="btnActivityFilter" data-bs-auto-close="outside">
                            <div class="mb-2">
                                <label class="form-label small mb-1">Company</label>
                                <select class="form-select form-select-sm" id="activityPartyFilter">
                                    <option value="">All companies</option>
                                </select>
                            </div>

                            <?php if (($user['role'] ?? '') === 'admin'): ?>
                                <div class="mb-2">
                                    <label class="form-label small mb-1">Sales owner</label>
                                    <select class="form-select form-select-sm" id="activityOwnerFilter">
                                        <option value="">All sales owners</option>
                                    </select>
                                </div>
                            <?php else: ?>
                                <div class="mb-2">
                                    <label class="form-label small mb-1">Sales owner</label>
                                    <select class="form-select form-select-sm" id="activityOwnerFilter" disabled>
                                        <option value="<?= (int)($user['id'] ?? 0) ?>">Myself</option>
                                    </select>
                                </div>
                            <?php endif; ?>

                            <div class="d-flex justify-content-between align-items-center gap-2 mt-2">
                                <button type="button" class="btn btn-sm btn-outline-secondary" id="btnClearActivityFilter" title="Clear filter">
                                    <i class="bi bi-x-circle"></i>
                                </button>
                                <small class="text-muted" id="activityFeedStatus">Live</small>
                            </div>
                        </div>
                    </div>

                    <button type="button" class="btn btn-sm btn-outline-secondary" id="btnRefreshActivityFeed">
                        <i class="bi bi-arrow-clockwise"></i>
                    </button>
                </div>
            </div>
            <div class="card-body">
                <div id="activityFeedList"><p class="text-muted small mb-0">Loading…</p></div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mt-0">
    <div class="col-12">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>My Tasks</span>
                <div class="d-flex gap-2 align-items-center">
                    <small class="text-muted" id="tasksFeedStatus">Live</small>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="btnRefreshTasks" title="Refresh">
                        <i class="bi bi-arrow-clockwise"></i>
                    </button>
                </div>
            </div>
            <div class="card-body">
                <?php if (($user['role'] ?? '') === 'admin'): ?>
                <div class="border rounded p-3 bg-light mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <div class="fw-semibold">Assign a task</div>
                        <small class="text-muted">Admin only</small>
                    </div>
                    <div class="row g-2">
                        <div class="col-md-4">
                            <label class="form-label">Assigned to</label>
                            <select class="form-select" id="taskAssignee"></select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Due date</label>
                            <input type="date" class="form-control" id="taskDueDate">
                        </div>
                        <div class="col-md-5">
                            <label class="form-label">Title</label>
                            <input type="text" class="form-control" id="taskTitle" placeholder="e.g. Follow up meeting">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Description (optional)</label>
                            <textarea class="form-control" id="taskDescription" rows="2" placeholder="Add notes for the sales owner"></textarea>
                        </div>
                        <div class="col-12 d-flex gap-2">
                            <button type="button" class="btn btn-primary" id="btnCreateTask">
                                <i class="bi bi-plus-lg me-1"></i>Create & assign
                            </button>
                            <button type="button" class="btn btn-outline-secondary" id="btnClearTaskForm">
                                Clear
                            </button>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <div id="tasksList"><p class="text-muted small mb-0">Loading…</p></div>
            </div>
        </div>
    </div>
</div>

<script>
let lastActivityId = 0;
let activityFeedTimer = null;
let tasksTimer = null;
const isAdmin = <?= (($user['role'] ?? '') === 'admin') ? 'true' : 'false' ?>;
const currentUserId = <?= (int)($user['id'] ?? 0) ?>;

document.addEventListener('DOMContentLoaded', async function() {
    if (window.AccountContext) AccountContext.mountSearch({ inputId: 'accountSearchInput', resultsId: 'accountSearchResults' });
    loadDealSummary();
    const activityPartyFilter = document.getElementById('activityPartyFilter');
    const activityOwnerFilter = document.getElementById('activityOwnerFilter');
    const btnClearActivityFilter = document.getElementById('btnClearActivityFilter');

    // Load party list for filtering activities (company-wise updates)
    if (activityPartyFilter) {
        try {
            const r = await apiCall('/api/parties');
            const parties = (r.data || []);
            activityPartyFilter.innerHTML = '<option value="">All companies</option>' + parties.map(p => {
                const id = p.id;
                const name = escapeHtml(p.name || 'Unnamed');
                return '<option value="' + id + '">' + name + '</option>';
            }).join('');
        } catch (e) {
            console.error(e);
        }
    }

    // Load sales owner list for admin (non-admin already has "Myself" and is disabled)
    if (activityOwnerFilter && isAdmin) {
        try {
            const r = await apiCall('/api/crm/users/options');
            const list = (r.data || []);
            activityOwnerFilter.innerHTML = '<option value="">All sales owners</option>' + list.map(u => {
                return '<option value="' + u.id + '">' + escapeHtml(u.name || 'User') + '</option>';
            }).join('');
        } catch (e) {
            console.error(e);
        }
    }

    if (btnClearActivityFilter) {
        btnClearActivityFilter.addEventListener('click', function() {
            if (activityPartyFilter) activityPartyFilter.value = '';
            if (activityOwnerFilter) {
                if (isAdmin) activityOwnerFilter.value = '';
                else activityOwnerFilter.value = String(currentUserId);
            }
            lastActivityId = 0;
            loadActivityFeed(true);
        });
    }

    if (activityPartyFilter) {
        activityPartyFilter.addEventListener('change', function() {
            lastActivityId = 0;
            loadActivityFeed(true);
        });
    }
    if (activityOwnerFilter) {
        activityOwnerFilter.addEventListener('change', function() {
            lastActivityId = 0;
            loadActivityFeed(true);
        });
    }

    document.getElementById('btnRefreshActivityFeed').addEventListener('click', function() {
        loadActivityFeed(true);
    });
    loadActivityFeed(true);
    activityFeedTimer = setInterval(() => loadActivityFeed(false), 6000);

    document.getElementById('btnRefreshTasks').addEventListener('click', function() {
        loadTasks(true);
    });
    loadTasks(true);
    tasksTimer = setInterval(() => loadTasks(false), 10000);

    if (isAdmin) {
        loadTaskAssignees();
        document.getElementById('btnCreateTask').addEventListener('click', createTask);
        document.getElementById('btnClearTaskForm').addEventListener('click', clearTaskForm);
    }
});
async function loadDealSummary() {
    const el = document.getElementById('dealStageSummary');
    if (!el) return;
    try {
        const res = await apiCall('/api/crm/deals/summary');
        const stages = (res.data && res.data.stages) || [];
        if (!stages.length) {
            el.innerHTML = '<a class="small" href="/crm/deals/new">Capture the first enquiry</a>';
            return;
        }
        el.innerHTML = stages.map(function (s) {
            return '<a class="badge bg-light text-dark border py-2 px-3 text-decoration-none" href="/crm/deals?stage=' + s.stage + '">' +
                s.stage + '. ' + escapeHtml(s.label) + ' <strong class="ms-1">' + s.active_deals + '</strong></a>';
        }).join('');
    } catch (e) {
        el.innerHTML = '<span class="text-danger small">' + escapeHtml(e.message) + '</span>';
    }
}
function escapeHtml(s) {
    if (s == null) return '';
    const d = document.createElement('div');
    d.textContent = s;
    return d.innerHTML;
}

function timeAgo(iso) {
    if (!iso) return '';
    const dt = new Date(iso.replace(' ', 'T'));
    if (isNaN(dt.getTime())) return iso;
    const sec = Math.floor((Date.now() - dt.getTime()) / 1000);
    if (sec < 60) return sec + 's ago';
    const min = Math.floor(sec / 60);
    if (min < 60) return min + 'm ago';
    const hr = Math.floor(min / 60);
    if (hr < 24) return hr + 'h ago';
    const d = Math.floor(hr / 24);
    return d + 'd ago';
}

async function loadActivityFeed(force = false) {
    const el = document.getElementById('activityFeedList');
    const statusEl = document.getElementById('activityFeedStatus');
    try {
        const partyFilterEl = document.getElementById('activityPartyFilter');
        const partyId = partyFilterEl ? partyFilterEl.value : '';
        const ownerFilterEl = document.getElementById('activityOwnerFilter');
        const ownerId = ownerFilterEl ? ownerFilterEl.value : '';

        statusEl.textContent = (partyId || ownerId) ? 'Filtered' : 'Live';
        const limit = (partyId || ownerId) ? 200 : 15; // show more updates when filters are selected

        let url = '/api/crm/activities?limit=' + limit;
        if (partyId) url += '&party_id=' + encodeURIComponent(partyId);
        if (ownerId) url += '&created_by=' + encodeURIComponent(ownerId);
        const r = await apiCall(url);
        const list = (r.data || []);
        if (!list.length) {
            el.innerHTML = '<p class="text-muted small mb-0">No activities yet.</p>';
            lastActivityId = 0;
            return;
        }
        const newestId = list[0].id || 0;
        if (!force && newestId === lastActivityId) return;
        lastActivityId = newestId;

        const icon = (t) => ({
            call: 'telephone',
            meeting: 'people',
            visit: 'geo-alt',
            whatsapp: 'whatsapp',
            email: 'envelope',
            note: 'journal-text'
        }[t] || 'journal-text');

        el.innerHTML = list.map(a => {
            const party = a.party_name || (a.created_by_name || 'User');
            const subject = a.subject ? escapeHtml(a.subject) : '<span class="text-muted">(no subject)</span>';
            const who = a.created_by_name ? escapeHtml(a.created_by_name) : 'User';
            const when = timeAgo(a.activity_date || a.created_at);
            const desc = a.description ? ('<div class="text-muted small mt-1">' + escapeHtml(a.description).slice(0, 160) + (a.description.length > 160 ? '…' : '') + '</div>') : '';
            return (
                '<div class="d-flex gap-2 py-2 border-bottom">' +
                '<div class="text-primary" style="width:22px;"><i class="bi bi-' + icon(a.type) + '"></i></div>' +
                '<div class="flex-grow-1">' +
                '<div class="d-flex justify-content-between gap-2">' +
                '<div><a href="/crm/parties/' + a.party_id + '" class="text-decoration-none fw-semibold">' + escapeHtml(party) + '</a> · ' + subject + '</div>' +
                '<small class="text-muted">' + escapeHtml(when) + '</small>' +
                '</div>' +
                '<div class="text-muted small">' + escapeHtml(a.type || 'note') + ' · ' + who + '</div>' +
                desc +
                '</div>' +
                '</div>'
            );
        }).join('') + '<div class="pt-2"><a class="small text-decoration-none" href="/crm/deals">Open deals</a></div>';
    } catch (e) {
        statusEl.textContent = 'Offline';
        el.innerHTML = '<p class="text-muted small mb-0">Unable to load activity feed.</p>';
    }
}

async function loadTaskAssignees() {
    try {
        const r = await apiCall('/api/crm/users/options');
        const list = (r.data || []);
        const sel = document.getElementById('taskAssignee');
        if (!sel) return;
        sel.innerHTML = list.map(u => '<option value="' + u.id + '">' + escapeHtml(u.name || 'User') + '</option>').join('');
    } catch (e) {
        // If dropdown fails, leave it empty.
        console.error(e);
    }
}

function clearTaskForm() {
    const title = document.getElementById('taskTitle');
    const desc = document.getElementById('taskDescription');
    const due = document.getElementById('taskDueDate');
    const assignee = document.getElementById('taskAssignee');
    if (title) title.value = '';
    if (desc) desc.value = '';
    if (due) due.value = '';
    if (assignee && assignee.options && assignee.options.length) assignee.selectedIndex = 0;
}

async function createTask() {
    const titleEl = document.getElementById('taskTitle');
    const descEl = document.getElementById('taskDescription');
    const dueEl = document.getElementById('taskDueDate');
    const assigneeEl = document.getElementById('taskAssignee');

    const title = (titleEl && titleEl.value) ? titleEl.value.trim() : '';
    const assignedTo = assigneeEl ? assigneeEl.value : '';
    const description = descEl ? descEl.value.trim() : '';
    const due_date = dueEl && dueEl.value ? dueEl.value : '';

    if (!title) {
        showError('Task title is required.');
        return;
    }
    if (!assignedTo) {
        showError('Please select an assignee.');
        return;
    }

    try {
        showError('');
        const r = await apiCall('/api/crm/tasks', {
            method: 'POST',
            body: JSON.stringify({
                title: title,
                description: description || null,
                due_date: due_date || null,
                assigned_to: assignedTo
            })
        });
        clearTaskForm();
        await loadTasks(true);
        showSuccess('Task assigned successfully.');
    } catch (e) {
        showError(e.message || 'Failed to create task');
    }
}

async function loadTasks(force = false) {
    const el = document.getElementById('tasksList');
    const statusEl = document.getElementById('tasksFeedStatus');
    try {
        statusEl.textContent = 'Live';
        const url = isAdmin ? '/api/crm/tasks?all=1' : '/api/crm/tasks';
        const r = await apiCall(url);
        const list = (r.data || []);

        if (!list.length) {
            el.innerHTML = '<p class="text-muted small mb-0">No tasks yet.</p>';
            return;
        }

        el.innerHTML = list.map(t => {
            const dueText = t.due_date ? ('Due: ' + escapeHtml(t.due_date)) : 'No due date';
            const desc = t.description ? ('<div class="text-muted small mt-1">' + escapeHtml(t.description).slice(0, 120) + (t.description.length > 120 ? '…' : '') + '</div>') : '';
            const statusBadge = t.status === 'completed'
                ? '<span class="badge bg-success">Completed</span>'
                : '<span class="badge bg-warning text-dark">Pending</span>';

            const deleteBtn = isAdmin
                ? '<button type="button" class="btn btn-sm btn-outline-danger btn-delete-task" data-task-id="' + t.id + '">Delete</button>'
                : '';

            const actionBtn = t.status === 'completed'
                ? deleteBtn
                : '<button type="button" class="btn btn-sm btn-success btn-mark-done" data-task-id="' + t.id + '">Mark done</button> ' + deleteBtn;

            return (
                '<div class="d-flex gap-2 py-2 border-bottom align-items-start">' +
                    '<div class="flex-grow-1">' +
                        '<div class="d-flex justify-content-between gap-2">' +
                            '<div class="fw-semibold">' + escapeHtml(t.title) + '</div>' +
                            statusBadge +
                        '</div>' +
                        '<div class="text-muted small mt-1">' + dueText + (isAdmin && t.assigned_to_name ? (' · ' + escapeHtml(t.assigned_to_name)) : '') + '</div>' +
                        desc +
                    '</div>' +
                    '<div class="pt-1">' + actionBtn + '</div>' +
                '</div>'
            );
        }).join('');

        // Attach click handlers for "Mark done" and "Delete" buttons
        el.querySelectorAll('.btn-mark-done').forEach(btn => {
            btn.addEventListener('click', async function() {
                const id = this.getAttribute('data-task-id');
                if (!id) return;
                try {
                    await apiCall('/api/crm/tasks/' + encodeURIComponent(id), {
                        method: 'PUT',
                        body: JSON.stringify({ status: 'completed' })
                    });
                    await loadTasks(true);
                    showSuccess('Task marked as completed.');
                } catch (e) {
                    showError(e.message || 'Failed to update task');
                }
            });
        });

        el.querySelectorAll('.btn-delete-task').forEach(btn => {
            btn.addEventListener('click', async function() {
                const id = this.getAttribute('data-task-id');
                if (!id) return;
                if (!confirm('Delete this task?')) return;
                try {
                    await apiCall('/api/crm/tasks/' + encodeURIComponent(id), {
                        method: 'DELETE'
                    });
                    await loadTasks(true);
                    showSuccess('Task deleted.');
                } catch (e) {
                    showError(e.message || 'Failed to delete task');
                }
            });
        });
    } catch (e) {
        statusEl.textContent = 'Offline';
        el.innerHTML = '<p class="text-muted small mb-0">Unable to load tasks.</p>';
    }
}
</script>
