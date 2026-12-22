<?php include __DIR__ . '/partials/admin-nav.php'; ?>
<div class="container-fluid">
<div id="error-container" class="error-message"></div>
<div id="success-container" class="success-message"></div>
    <div class="page-header">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
            <div>
                <h1 class="page-title"><i class="bi bi-link-45deg me-2"></i>Busy integration</h1>
                <p class="page-subtitle mb-0">Daily ledger and dispatch files are uploaded on Data feeds. This page keeps the old Busy status, logs, and invoice tools.</p>
            </div>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-outline-primary" onclick="refreshStatus()">
                    <i class="bi bi-arrow-clockwise me-1"></i> Refresh status
                </button>
            </div>
        </div>
    </div>

    <div class="alert alert-warning">
        Busy cannot push live ledger or dispatch data here. Upload the daily files on <a href="/data-feeds" class="alert-link">Data feeds</a>.
        The old webhook address is kept for reference and does not save incoming Busy posts.
    </div>

    <!-- Integration Status Card -->
    <div class="row">
        <div class="col-xl-12">
            <div class="card shadow mb-4">
                <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                    <h6 class="m-0 font-weight-bold text-primary">Integration Status</h6>
                    <div class="dropdown no-arrow">
                        <span class="badge bg-danger" id="statusBadge">Inert</span>
                    </div>
                </div>
                <div class="card-body">
                    <div class="row" id="integrationStatus">
                        <div class="col-md-3">
                            <div class="text-center">
                                <h5 class="text-primary" id="totalWebhooks">-</h5>
                                <small class="text-muted">Total Webhooks (30 days)</small>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="text-center">
                                <h5 class="text-success" id="successfulWebhooks">-</h5>
                                <small class="text-muted">Successful</small>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="text-center">
                                <h5 class="text-danger" id="failedWebhooks">-</h5>
                                <small class="text-muted">Failed</small>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="text-center">
                                <h5 class="text-info" id="lastWebhook">-</h5>
                                <small class="text-muted">Last Webhook</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Configuration Card -->
    <div class="row">
        <div class="col-xl-6">
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Webhook Configuration</h6>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label"><strong>Webhook URL:</strong></label>
                        <div class="input-group">
                            <input type="text" class="form-control" id="webhookUrl" readonly>
                            <button class="btn btn-outline-secondary" type="button" onclick="copyWebhookUrl()">
                                <i class="bi bi-clipboard"></i> Copy
                            </button>
                        </div>
                        <small class="form-text text-muted">This address is historical. Do not point Busy at it for daily ledger or dispatch uploads.</small>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label"><strong>Authentication:</strong></label>
                        <p class="text-muted mb-1">Send API key in header: <code>X-API-KEY: your-api-key</code></p>
                        <div class="alert alert-warning">
                            <i class="bi bi-exclamation-triangle"></i>
                            <strong>API key:</strong> The Busy key stays in the server settings. Do not paste it into this page.
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-xl-6">
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Expected Invoice Format</h6>
                </div>
                <div class="card-body">
                    <pre class="bg-light p-3 rounded"><code>{
  "invoice_no": "INV-2025-001",
  "invoice_date": "2025-10-03",
  "party_name": "ABC Construction Ltd",
  "product_name": "Sand",
  "quantity": 1,
  "product_rate": 850.00,
  "loading_weight_tons": 12.450,
  "order_no": "JLD-20250001",
  "company_name": "JLD Minerals Private Limited"
}</code></pre>
                    <small class="text-muted">
                        <strong>Required:</strong> invoice_no, invoice_date, party_name, product_name, product_rate (₹/MT)<br>
                        <strong>Optional:</strong> quantity (trucks, default 1), loading_weight_tons, order_no, company_name<br>
                        <strong>Dispatch team:</strong> use <a href="/dispatch">Dispatch Dashboard → Upload Busy Invoice</a> for CSV export from Busy.
                    </small>
                </div>
            </div>
        </div>
    </div>

    <div class="alert alert-info">
        Busy invoices are not pulled by a date-range sync. Upload the Busy CSV or PDF on
        <a href="/dispatch">Dispatch</a>, or upload the daily dispatch file on
        <a href="/data-feeds">Data feeds</a>.
    </div>

    <!-- Recent Webhook Logs -->
    <div class="row">
        <div class="col-xl-12">
            <div class="card shadow mb-4">
                <div class="card-header py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <h6 class="m-0 font-weight-bold text-primary">Invoice Import / Webhook Activity</h6>
                    <div class="d-flex align-items-center gap-2">
                        <label for="logLimit" class="form-label mb-0 small text-muted">Show</label>
                        <select class="form-select form-select-sm" id="logLimit" style="width: auto;" onchange="loadWebhookLogs()">
                            <option value="25">25</option>
                            <option value="50" selected>50</option>
                            <option value="100">100</option>
                            <option value="200">200</option>
                            <option value="500">500</option>
                        </select>
                    </div>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered" id="webhookLogsTable">
                            <thead>
                                <tr>
                                    <th>Invoice No</th>
                                    <th>Status</th>
                                    <th>Received At</th>
                                    <th>Processed At</th>
                                    <th>Error Message</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td colspan="6" class="text-center text-muted">Loading webhook logs...</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Load integration status on page load
document.addEventListener('DOMContentLoaded', function() {
    loadIntegrationStatus();
    loadWebhookLogs();
});

function showAlert(message, type = 'info') {
    if (type === 'success' && typeof showSuccess === 'function') {
        showSuccess(message);
        return;
    }
    if (typeof showError === 'function') {
        showError(message);
        return;
    }
    console.log(`[${type}] ${message}`);
}

function selectedLogLimit() {
    const select = document.getElementById('logLimit');
    const value = select ? parseInt(select.value, 10) : 50;
    return Number.isFinite(value) && value > 0 ? value : 50;
}

async function loadIntegrationStatus() {
    try {
        const response = await apiCall(`/api/busy/status?log_limit=${selectedLogLimit()}`);
        const data = response.data;
        
        document.getElementById('webhookUrl').value = data.webhook_url;
        const badge = document.getElementById('statusBadge');
        if (badge) {
            badge.textContent = data.status === 'inert' ? 'Inert' : (data.status || 'Unknown');
            badge.className = data.status === 'inert' ? 'badge bg-danger' : 'badge bg-secondary';
        }
        document.getElementById('totalWebhooks').textContent = data.last_30_days.total_webhooks;
        document.getElementById('successfulWebhooks').textContent = data.last_30_days.successful;
        document.getElementById('failedWebhooks').textContent = data.last_30_days.failed;
        
        const lastWebhook = data.last_30_days.last_webhook;
        document.getElementById('lastWebhook').textContent = lastWebhook ? formatDateTime(lastWebhook) : 'Never';

        renderWebhookLogs(data.recent_logs || []);
            
    } catch (error) {
        console.error('Failed to load integration status:', error);
        const tbody = document.querySelector('#webhookLogsTable tbody');
        if (tbody) {
            tbody.innerHTML = `<tr><td colspan="6" class="text-center text-danger">${escapeHtml(error.message || 'Failed to load activity')}</td></tr>`;
        }
        showAlert('Failed to load integration status', 'danger');
    }
}

async function loadWebhookLogs() {
    await loadIntegrationStatus();
}

function renderWebhookLogs(logs) {
    const tbody = document.querySelector('#webhookLogsTable tbody');
    if (!logs.length) {
        tbody.innerHTML = '<tr><td colspan="6" class="text-center text-muted">No invoice import activity yet</td></tr>';
        return;
    }
    tbody.innerHTML = logs.map(log => {
        const statusClass = log.status === 'success' ? 'success' : log.status === 'error' ? 'danger' : 'secondary';
        return `<tr>
            <td>${escapeHtml(log.invoice_no || '—')}</td>
            <td><span class="badge bg-${statusClass}">${escapeHtml(log.status || '—')}</span></td>
            <td>${log.created_at ? formatDateTime(log.created_at) : '—'}</td>
            <td>${log.processed_at ? formatDateTime(log.processed_at) : '—'}</td>
            <td>${log.error_message ? escapeHtml(log.error_message) : '—'}</td>
            <td><a href="/dispatch/daily?all_dates=1" class="btn btn-sm btn-outline-secondary">Ledger</a></td>
        </tr>`;
    }).join('');
}

function copyWebhookUrl() {
    const webhookUrl = document.getElementById('webhookUrl');
    webhookUrl.select();
    document.execCommand('copy');
    showAlert('Webhook URL copied to clipboard', 'success');
}

function refreshStatus() {
    loadIntegrationStatus();
    loadWebhookLogs();
    showAlert('Status refreshed', 'success');
}
</script>


