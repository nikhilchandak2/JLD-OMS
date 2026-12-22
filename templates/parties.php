<?php if (in_array($user['role'] ?? '', ['admin', 'accounts'], true)): ?>
<?php include __DIR__ . '/partials/accounts-nav.php'; ?>
<?php else: ?>
<?php include __DIR__ . '/partials/admin-nav.php'; ?>
<?php endif; ?>
<div class="page-header">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
        <div>
            <h1 class="page-title">
                <i class="bi bi-person-circle me-2"></i>Parties
            </h1>
            <p class="page-subtitle">Customer records, credit limits, and receivable balances.</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <?php if (in_array($user['role'] ?? '', ['entry', 'admin', 'accounts', 'crm'], true)): ?>
            <a href="/admin/parties/import" class="btn btn-outline-primary"><i class="bi bi-upload me-1"></i> Import from CSV</a>
            <?php endif; ?>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#partyModal" onclick="openPartyModal()">
                <i class="bi bi-plus-circle me-1"></i> Add New Party
            </button>
        </div>
    </div>
</div>

<div id="error-container" class="error-message"></div>
<?php $feedKey = 'ledger'; $mode = 'group'; include __DIR__ . '/partials/data-as-of-banner.php'; ?>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span><i class="bi bi-table me-2"></i>All Parties</span>
        <label class="mb-0">
            <span class="visually-hidden">Find a party</span>
            <input type="search" class="form-control form-control-sm" id="partySearch" placeholder="Name, GST, or contact" style="min-width: 16rem;">
        </label>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="partiesTable">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Status</th>
                        <th class="text-end">Credit limit</th>
                        <th class="text-end">Outstanding</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr><td colspan="5" class="text-center text-muted p-4">Loading…</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="partyModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="partyModalTitle">Add New Party</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="partyForm">
                <div class="modal-body">
                    <input type="hidden" id="partyId" name="id">

                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="partyName" class="form-label">Party Name *</label>
                                <input type="text" class="form-control" id="partyName" name="name" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="contactPerson" class="form-label">Contact Person</label>
                                <input type="text" class="form-control" id="contactPerson" name="contact_person">
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="gstNumber" class="form-label">GST No.</label>
                        <input type="text" class="form-control text-uppercase" id="gstNumber" name="gst_number" maxlength="15" placeholder="15-character GSTIN if known">
                        <div class="form-text">Optional. If entered, it must be unique and 15 characters.</div>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="phone" class="form-label">Phone</label>
                                <input type="tel" class="form-control" id="phone" name="phone">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="email" class="form-label">Email</label>
                                <input type="text" class="form-control" id="email" name="email">
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="address" class="form-label">Address</label>
                        <textarea class="form-control" id="address" name="address" rows="3"></textarea>
                    </div>

                    <div class="mb-3">
                        <label for="creditLimit" class="form-label">Credit Limit</label>
                        <input type="number"
                               class="form-control"
                               id="creditLimit"
                               name="credit_limit"
                               min="0"
                               step="0.01"
                               placeholder="e.g., 500000">
                        <div class="form-text">Used for credit limit checks when creating orders.</div>
                    </div>

                    <div class="mb-3">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="isActive" name="is_active" checked>
                            <label class="form-check-label" for="isActive">
                                Active
                            </label>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Party</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="receivablesModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="receivablesTitle">Receivables</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2"><strong>Outstanding:</strong> <span id="receivablesOutstanding">—</span></p>
                <p class="mb-3"><strong>Credit limit:</strong> <span id="receivablesLimit">—</span></p>
                <div id="receivablesEntries" class="table-responsive"></div>
            </div>
        </div>
    </div>
</div>

<script>
const canDeleteParties = <?= !empty($can_delete_parties) ? 'true' : 'false' ?>;
const canOpenCrm = <?= !empty($can_open_crm) ? 'true' : 'false' ?>;
let parties = [];
let outstandingByParty = {};
let editingPartyId = null;

document.addEventListener('DOMContentLoaded', function() {
    loadParties();
});

document.getElementById('partySearch').addEventListener('input', renderPartiesTable);

async function loadParties() {
    const tbody = document.querySelector('#partiesTable tbody');
    tbody.innerHTML = '<tr><td colspan="5" class="text-center text-muted p-4">Loading…</td></tr>';
    try {
        const [partyResponse, agingResponse] = await Promise.all([
            fetch('/api/parties').then(r => r.json()),
            apiCall('/api/crm/receivables/aging').catch(() => ({ data: [] }))
        ]);
        if (!partyResponse.success) {
            showAlert('Error loading parties: ' + (partyResponse.error || 'Unknown error'), 'danger');
            tbody.innerHTML = '<tr><td colspan="5" class="text-center text-danger p-4">Could not load parties.</td></tr>';
            return;
        }
        parties = partyResponse.data || [];
        outstandingByParty = {};
        (agingResponse.data || []).forEach(row => {
            outstandingByParty[Number(row.party_id)] = Number(row.outstanding || 0);
        });
        renderPartiesTable();
        const requested = Number(new URLSearchParams(location.search).get('party_id') || 0);
        if (requested && parties.some(party => Number(party.id) === requested)) {
            viewReceivables(requested);
        }
    } catch (error) {
        showAlert('Error loading parties: ' + error.message, 'danger');
        tbody.innerHTML = '<tr><td colspan="5" class="text-center p-4"><button type="button" class="btn btn-outline-primary" onclick="loadParties()">Retry</button></td></tr>';
    }
}

function renderPartiesTable() {
    const tbody = document.querySelector('#partiesTable tbody');
    const query = document.getElementById('partySearch').value.trim().toLowerCase();
    const visible = parties.filter(party => {
        if (!query) return true;
        return [party.name, party.gst_number, party.contact_person, party.phone]
            .some(value => String(value || '').toLowerCase().includes(query));
    });
    if (!parties.length) {
        tbody.innerHTML = '<tr><td colspan="5" class="text-center text-muted p-4">No parties yet.</td></tr>';
        return;
    }
    if (!visible.length) {
        tbody.innerHTML = '<tr><td colspan="5" class="text-center text-muted p-4">No parties match that search.</td></tr>';
        return;
    }
    tbody.innerHTML = visible.map(party => {
        const id = Number(party.id) || 0;
        const outstanding = outstandingByParty[id];
        const overLimit = party.credit_limit != null && outstanding != null && outstanding > Number(party.credit_limit);
        return `<tr>
            <td>${escapeHtml(party.name)}</td>
            <td><span class="badge ${party.is_active ? 'bg-success' : 'bg-secondary'}">${party.is_active ? 'Active' : 'Inactive'}</span></td>
            <td class="text-end">${party.credit_limit != null ? Number(party.credit_limit).toFixed(2) : '—'}</td>
            <td class="text-end">${outstanding != null ? Number(outstanding).toFixed(2) : '—'}${overLimit ? ' <span class="badge bg-danger">Over limit</span>' : ''}</td>
            <td class="text-end">
                ${canOpenCrm
                    ? `<a href="/crm/parties/${id}" class="btn btn-sm btn-outline-success me-1" title="CRM view (profile, samples, receivables)">CRM</a>`
                    : `<button type="button" class="btn btn-sm btn-outline-success me-1" onclick="viewReceivables(${id})">Receivables</button>`}
                <button class="btn btn-sm btn-outline-primary me-1" onclick="editParty(${id})" title="Edit party"><i class="bi bi-pencil"></i></button>
                ${canDeleteParties ? `<button class="btn btn-sm btn-outline-danger" onclick="deleteParty(${id})" title="Delete party (admin only)"><i class="bi bi-trash"></i></button>` : ''}
            </td>
        </tr>`;
    }).join('');
}

async function viewReceivables(partyId) {
    const party = parties.find(p => Number(p.id) === Number(partyId));
    document.getElementById('receivablesTitle').textContent = party ? party.name : 'Receivables';
    document.getElementById('receivablesOutstanding').textContent = 'Loading…';
    document.getElementById('receivablesLimit').textContent = '—';
    document.getElementById('receivablesEntries').innerHTML = '<p class="text-muted mb-0">Loading…</p>';
    const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('receivablesModal'));
    modal.show();
    try {
        const response = await apiCall('/api/crm/parties/' + Number(partyId) + '/receivables');
        const data = response.data || {};
        document.getElementById('receivablesOutstanding').textContent = Number(data.outstanding || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        document.getElementById('receivablesLimit').textContent = data.credit_limit != null ? Number(data.credit_limit).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : '—';
        const entries = data.entries || [];
        if (!entries.length) {
            document.getElementById('receivablesEntries').innerHTML = '<p class="text-muted mb-0">No receivable entries for this party.</p>';
            return;
        }
        document.getElementById('receivablesEntries').innerHTML = '<table class="table table-sm mb-0"><thead><tr><th>Date</th><th>Type</th><th class="text-end">Amount</th><th>Reference</th></tr></thead><tbody>' +
            entries.map(entry => `<tr><td>${escapeHtml(entry.entry_date || '')}</td><td>${escapeHtml(entry.entry_type || '')}</td><td class="text-end">${Number(entry.amount || 0).toFixed(2)}</td><td>${escapeHtml(entry.reference || '')}</td></tr>`).join('') +
            '</tbody></table>';
    } catch (error) {
        document.getElementById('receivablesOutstanding').textContent = '—';
        document.getElementById('receivablesEntries').innerHTML = `<p class="text-danger mb-0">${escapeHtml(error.message || 'Could not load receivables.')}</p>`;
    }
}

function openPartyModal(partyId = null) {
    editingPartyId = partyId;
    const form = document.getElementById('partyForm');
    const title = document.getElementById('partyModalTitle');

    form.reset();

    if (partyId) {
        title.textContent = 'Edit Party';
        const party = parties.find(p => Number(p.id) === Number(partyId));
        if (party) {
            document.getElementById('partyId').value = party.id;
            document.getElementById('partyName').value = party.name;
            document.getElementById('contactPerson').value = party.contact_person || '';
            document.getElementById('gstNumber').value = party.gst_number || '';
            document.getElementById('phone').value = party.phone || '';
            document.getElementById('email').value = party.email || '';
            document.getElementById('address').value = party.address || '';
            document.getElementById('isActive').checked = party.is_active;
            document.getElementById('creditLimit').value = party.credit_limit != null ? party.credit_limit : '';
        }
    } else {
        title.textContent = 'Add New Party';
        document.getElementById('isActive').checked = true;
        document.getElementById('creditLimit').value = '';
    }
}

function editParty(partyId) {
    openPartyModal(partyId);
    new bootstrap.Modal(document.getElementById('partyModal')).show();
}

async function deleteParty(partyId) {
    const party = parties.find(p => Number(p.id) === Number(partyId));
    if (!party) return;

    if (!confirm(`Are you sure you want to delete "${party.name}"?`)) {
        return;
    }

    try {
        const response = await fetch(`/api/parties/${partyId}`, {
            method: 'DELETE',
            headers: {
                'X-CSRF-Token': csrfToken
            }
        });

        const result = await response.json();

        if (result.success) {
            showAlert('Party deleted successfully', 'success');
            loadParties();
        } else {
            showAlert('Error deleting party: ' + result.error, 'danger');
        }
    } catch (error) {
        showAlert('Error deleting party: ' + error.message, 'danger');
    }
}

document.getElementById('partyForm').addEventListener('submit', async function(e) {
    e.preventDefault();

    const formData = new FormData(this);
    const data = {
        name: formData.get('name'),
        contact_person: formData.get('contact_person'),
        gst_number: String(formData.get('gst_number') || '').trim().toUpperCase(),
        phone: formData.get('phone'),
        email: formData.get('email'),
        address: formData.get('address'),
        is_active: formData.has('is_active'),
        credit_limit: formData.get('credit_limit') !== null && String(formData.get('credit_limit')).trim() !== ''
            ? parseFloat(formData.get('credit_limit'))
            : null
    };

    try {
        let response;
        if (editingPartyId) {
            response = await fetch(`/api/parties/${editingPartyId}`, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': csrfToken
                },
                body: JSON.stringify(data)
            });
        } else {
            response = await fetch('/api/parties', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': csrfToken
                },
                body: JSON.stringify(data)
            });
        }

        const result = await response.json();

        if (result.success) {
            showAlert(result.message, 'success');
            bootstrap.Modal.getInstance(document.getElementById('partyModal')).hide();
            loadParties();
        } else {
            showAlert('Error: ' + result.error, 'danger');
        }
    } catch (error) {
        showAlert('Error: ' + error.message, 'danger');
    }
});

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text == null ? '' : text;
    return div.innerHTML;
}

function showAlert(message, type) {
    const alertDiv = document.createElement('div');
    alertDiv.className = `alert alert-${type} alert-dismissible fade show`;
    const safeMessage = escapeHtml(message);
    alertDiv.innerHTML = `
        ${safeMessage}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    `;

    const container = document.querySelector('.container-fluid') || document.getElementById('omsMain');
    if (container) container.insertBefore(alertDiv, container.firstChild);

    setTimeout(() => {
        alertDiv.remove();
    }, 5000);
}
</script>
