<?php $canUpload = (new \App\Services\DataFeedPolicy())->can($user['role'] ?? null, \App\Services\DataFeedPolicy::UPLOAD); ?>
<?php include __DIR__ . '/../partials/accounts-nav.php'; ?>
<div class="page-header">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3">
        <div>
            <h1 class="page-title"><i class="bi bi-cloud-arrow-up me-2"></i>Data feeds</h1>
            <p class="page-subtitle mb-0">Manual daily upload of ledger and dispatch files. These figures are never live.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="/data-feeds/unmatched" class="btn btn-outline-warning">
                <i class="bi bi-person-x me-1"></i>Unmatched parties
            </a>
            <?php if ($canUpload): ?>
            <a href="/data-feeds/upload" class="btn btn-primary">
                <i class="bi bi-upload me-1"></i>Upload a file
            </a>
            <?php endif; ?>
        </div>
    </div>
</div>

<div id="error-container" class="error-message"></div>
<div id="success-container" class="error-message"></div>

<?php $feedKey = 'ledger'; $mode = 'group'; include __DIR__ . '/../partials/data-as-of-banner.php'; ?>
<?php $feedKey = 'dispatch_day_file'; $mode = 'group'; include __DIR__ . '/../partials/data-as-of-banner.php'; ?>

<div class="card mt-4">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle" id="feedsTable">
                <thead>
                    <tr>
                        <th>Feed</th>
                        <th>Company</th>
                        <th>Owner</th>
                        <th>Deadline (IST)</th>
                        <th>Last run</th>
                        <th>As of</th>
                        <th>State</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr><td colspan="8" class="text-muted text-center">Loading…</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', loadDashboard);

async function loadDashboard() {
    try {
        const response = await apiCall('/api/data-feeds');
        const items = (response.data && response.data.feeds) || [];
        const tbody = document.querySelector('#feedsTable tbody');
        if (items.length === 0) {
            tbody.innerHTML = '<tr><td colspan="8" class="text-muted text-center">No feeds configured.</td></tr>';
            return;
        }
        tbody.innerHTML = items.map(item => {
            const feed = item.feed;
            const run = item.latest_run;
            const fresh = item.freshness || {};
            const state = fresh.state || 'missing';
            const badge = stateBadge(state);
            const last = run
                ? `<a href="/data-feeds/runs/${run.id}">#${run.id} ${escapeHtml(run.status === 'validated' && Number(run.rows_rejected) > 0 ? 'validated · promote blocked' : run.status)}</a><div class="small text-muted">${escapeHtml(run.original_filename || '')}</div>`
                : '<span class="text-muted">None</span>';
            return `<tr>
                <td>${escapeHtml(feed.display_name)}</td>
                <td>${escapeHtml(feed.company_name)}</td>
                <td>${escapeHtml(feed.owner_name || '—')}</td>
                <td>${escapeHtml(feed.deadline_local_time)}</td>
                <td>${last}</td>
                <td>${fresh.as_of ? formatDateTime(fresh.as_of) : '—'}</td>
                <td>${badge}</td>
                <td class="text-end">
                    <?php if ($canUpload): ?>
                    <a class="btn btn-sm btn-outline-primary" href="/data-feeds/upload?feed_key=${encodeURIComponent(feed.feed_key)}&company_id=${feed.company_id}">Re-upload</a>
                    <?php endif; ?>
                </td>
            </tr>`;
        }).join('');
    } catch (e) {
        showError(e.message);
    }
}

function stateBadge(state) {
    const map = {
        fresh: ['success', 'Up to date'],
        late: ['warning', 'Late'],
        stale: ['danger', 'Outdated'],
        missing: ['danger', 'Not uploaded'],
        missing_entity: ['danger', 'Incomplete']
    };
    const [tone, label] = map[state] || ['secondary', state];
    return `<span class="badge bg-${tone}">${escapeHtml(label)}</span>`;
}
</script>
