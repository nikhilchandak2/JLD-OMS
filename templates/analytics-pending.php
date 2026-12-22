<?php include __DIR__ . '/partials/reports-nav.php'; ?>
<div class="page-header">
    <div class="d-flex justify-content-between align-items-start">
        <div>
            <h1 class="page-title">
                <i class="bi bi-hourglass-split me-2"></i>Pending orders
            </h1>
            <p class="page-subtitle">Pending and partial orders for the company selected in the header. Apply keeps the cards and the list on the same filters.</p>
        </div>
        <a href="/orders?status=pending,partial" class="btn btn-outline-primary">
            <i class="bi bi-list-ul me-1"></i> All open orders
        </a>
    </div>
</div>

<div id="error-container" class="error-message"></div>
<div id="loading" class="loading">
    <div class="spinner-border" role="status">
        <span class="visually-hidden">Loading...</span>
    </div>
    <p>Loading pending orders analytics...</p>
</div>

<!-- Summary Cards -->
<div class="row mb-4" id="pendingSummary">
    <!-- Cards will be populated by JavaScript -->
</div>

<!-- Filters -->
<div class="card mb-4">
    <div class="card-header">
        <i class="bi bi-funnel me-2"></i>Filters & Analysis
    </div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-4">
                <label for="filterPriority" class="form-label">Priority</label>
                <select class="form-select" id="filterPriority">
                    <option value="">All Priorities</option>
                    <option value="urgent">Urgent</option>
                    <option value="normal">Normal</option>
                </select>
            </div>
            <div class="col-md-4">
                <label for="filterAge" class="form-label">Order Age</label>
                <select class="form-select" id="filterAge">
                    <option value="">All Ages</option>
                    <option value="today">Today</option>
                    <option value="week">Up to 7 days old</option>
                    <option value="month">Up to 30 days old</option>
                    <option value="old">Older than 30 days</option>
                </select>
            </div>
            <div class="col-md-4 d-flex align-items-end">
                <button class="btn btn-primary w-100" onclick="loadAnalytics()">
                    <i class="bi bi-search me-1"></i> Apply Filters
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Charts Row -->
<div class="row mb-4">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header">
                <i class="bi bi-pie-chart me-2"></i>Pending by Priority
            </div>
            <div class="card-body">
                <canvas id="priorityChart" width="400" height="200"></canvas>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card">
            <div class="card-header">
                <i class="bi bi-bar-chart me-2"></i>Pending by Company
            </div>
            <div class="card-body">
                <canvas id="companyChart" width="400" height="200"></canvas>
            </div>
        </div>
    </div>
</div>

<!-- Urgent Orders Alert -->
<div class="row mb-4" id="urgentAlert" style="display: none;">
    <div class="col-12">
        <div class="alert alert-danger">
            <h5><i class="bi bi-exclamation-triangle me-2"></i>Urgent Orders Requiring Attention</h5>
            <div id="urgentOrdersList"></div>
        </div>
    </div>
</div>

<!-- Pending Orders Table -->
<div class="card">
    <div class="card-header">
        <i class="bi bi-table me-2"></i>Pending Orders
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-striped" id="pendingTable">
                <thead>
                    <tr>
                        <th>Order No.</th>
                        <th>Date</th>
                        <th>Age</th>
                        <th>Company</th>
                        <th>Party</th>
                        <th>Product</th>
                        <th class="text-end">Ordered</th>
                        <th class="text-end">Dispatched</th>
                        <th class="text-end">Pending</th>
                        <th>Priority</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <!-- Data will be populated by JavaScript -->
                </tbody>
            </table>
        </div>
        
        <!-- Pagination -->
        <nav aria-label="Pending orders pagination" class="mt-3">
            <ul class="pagination justify-content-center" id="pagination">
                <!-- Pagination will be populated by JavaScript -->
            </ul>
        </nav>
    </div>
</div>

<script>
const pageSize = 50;
let appliedFilters = new URLSearchParams();
let requestId = 0;
let priorityChart = null;
let companyChart = null;

function loadAnalytics() {
    appliedFilters = new URLSearchParams({
        priority: document.getElementById('filterPriority').value,
        age: document.getElementById('filterAge').value
    });
    changePage(1);
}

async function changePage(page) {
    const request = ++requestId;
    const loading = document.getElementById('loading');
    loading.style.display = 'block';
    showError('');
    
    try {
        const params = new URLSearchParams(appliedFilters);
        params.set('status', 'pending,partial');
        params.set('limit', pageSize);
        params.set('offset', (page - 1) * pageSize);
        const [ordersResponse, analyticsResponse] = await Promise.all([
            apiCall(`/api/orders?${params}`),
            apiCall(`/api/analytics/pending?${appliedFilters}`)
        ]);
        if (request !== requestId) return;

        updatePendingSummary(analyticsResponse.data.summary);
        updatePendingTable(ordersResponse.data, analyticsResponse.data.summary.as_of_date);
        updatePagination(ordersResponse.pagination);
        updateCharts(analyticsResponse.data);
        updateUrgentAlert(analyticsResponse.data.urgent_orders);
        
    } catch (error) {
        if (request === requestId) showError(error.message);
    } finally {
        if (request === requestId) loading.style.display = 'none';
    }
}

function updatePendingSummary(summary) {
    const container = document.getElementById('pendingSummary');
    container.innerHTML = `
        <div class="col-md-3">
            <div class="card bg-warning text-white">
                <div class="card-body text-center">
                    <h3>${summary.total_pending}</h3>
                    <h6>Pending Orders</h6>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card bg-danger text-white">
                <div class="card-body text-center">
                    <h3>${summary.urgent_pending}</h3>
                    <h6>Urgent Pending</h6>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card bg-info text-white">
                <div class="card-body text-center">
                    <h3>${summary.pending_trucks}</h3>
                    <h6>Pending Trucks</h6>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card bg-secondary text-white">
                <div class="card-body text-center">
                    <h3>${summary.avg_age} days</h3>
                    <h6>Average Age</h6>
                </div>
            </div>
        </div>
    `;
}

function updatePendingTable(orders, asOfDate) {
    const tbody = document.querySelector('#pendingTable tbody');
    
    if (orders.length === 0) {
        tbody.innerHTML = '<tr><td colspan="11" class="text-center text-muted">No pending orders found</td></tr>';
        return;
    }
    
    const today = Date.parse(asOfDate);
    const rows = orders.map(order => {
        const ageInDays = (today - Date.parse(order.order_date)) / 86400000;
        
        let ageClass = '';
        if (ageInDays > 30) ageClass = 'text-danger';
        else if (ageInDays > 7) ageClass = 'text-warning';
        
        return `
            <tr>
                <td>
                    <strong>${order.order_no}</strong>
                    ${order.is_recurring ? '<span class="badge bg-info ms-1">Recurring</span>' : ''}
                </td>
                <td>${formatDate(order.order_date)}</td>
                <td class="${ageClass}"><strong>${ageInDays} days</strong></td>
                <td><span class="badge bg-primary">${order.company_name}</span></td>
                <td>${order.party_name}</td>
                <td>${order.product_name}</td>
                <td class="text-end">${order.order_qty_trucks}</td>
                <td class="text-end">${order.total_dispatched}</td>
                <td class="text-end"><strong>${order.pending_trucks}</strong></td>
                <td>${formatPriority(order.priority)}</td>
                <td>
                    <a href="/orders/${order.id}" class="btn btn-sm btn-outline-primary">
                        <i class="bi bi-eye"></i> View order
                    </a>
                </td>
            </tr>
        `;
    }).join('');
    
    tbody.innerHTML = rows;
}

function updateCharts(data) {
    // Priority Chart
    if (priorityChart) {
        priorityChart.destroy();
    }
    
    const priorityCtx = document.getElementById('priorityChart').getContext('2d');
    priorityChart = new Chart(priorityCtx, {
        type: 'doughnut',
        data: {
            labels: data.priority_breakdown.map(item => item.priority.charAt(0).toUpperCase() + item.priority.slice(1)),
            datasets: [{
                data: data.priority_breakdown.map(item => item.count),
                backgroundColor: data.priority_breakdown.map(item => item.priority === 'urgent' ? '#ed1d25' : '#6c757d')
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false
        }
    });
    
    // Company Chart
    if (companyChart) {
        companyChart.destroy();
    }
    
    const companyCtx = document.getElementById('companyChart').getContext('2d');
    companyChart = new Chart(companyCtx, {
        type: 'bar',
        data: {
            labels: data.company_breakdown.map(item => item.company_name),
            datasets: [{
                label: 'Pending Orders',
                data: data.company_breakdown.map(item => item.count),
                backgroundColor: '#ffc107'
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: {
                    beginAtZero: true
                }
            }
        }
    });
}

function updateUrgentAlert(urgentOrders) {
    const alertContainer = document.getElementById('urgentAlert');
    const listContainer = document.getElementById('urgentOrdersList');
    
    if (urgentOrders.length === 0) {
        alertContainer.style.display = 'none';
        return;
    }
    
    alertContainer.style.display = 'block';
    
    const urgentList = urgentOrders.map(order => `
        <div class="d-flex justify-content-between align-items-center border-bottom py-2">
            <div>
                <strong>${order.order_no}</strong> - ${order.party_name}
                <small class="text-muted d-block">${order.pending_trucks} trucks pending</small>
            </div>
            <div>
                <a href="/orders/${order.id}" class="btn btn-sm btn-light">View order</a>
            </div>
        </div>
    `).join('');
    
    listContainer.innerHTML = urgentList;
}

function updatePagination({total, limit, offset}) {
    const paginationContainer = document.getElementById('pagination');
    const totalPages = Math.ceil(total / limit);
    const page = Math.floor(offset / limit) + 1;

    if (totalPages <= 1) {
        paginationContainer.innerHTML = '';
        return;
    }

    paginationContainer.innerHTML = `
        <li class="page-item"><button class="page-link" onclick="changePage(${page - 1})" ${page === 1 ? 'disabled' : ''}>Previous</button></li>
        <li class="page-item"><span class="page-link">Page ${page} of ${totalPages}</span></li>
        <li class="page-item"><button class="page-link" onclick="changePage(${page + 1})" ${page >= totalPages ? 'disabled' : ''}>Next</button></li>
    `;
}

document.addEventListener('DOMContentLoaded', loadAnalytics);
</script>



