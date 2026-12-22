<?php
$canResolve = (new \App\Services\DataFeedPolicy())->can($user['role'] ?? null, \App\Services\DataFeedPolicy::RESOLVE_ALIAS);
include __DIR__ . '/../partials/accounts-nav.php';
?>
<div class="page-header">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb mb-0">
            <li class="breadcrumb-item"><a href="/data-feeds">Data feeds</a></li>
            <li class="breadcrumb-item active">Unmatched parties</li>
        </ol>
    </nav>
    <h1 class="page-title mt-2">Unmatched parties</h1>
    <p class="page-subtitle mb-0">Names and codes from uploaded files that do not match a party. Matching one saves an alias so it is never asked again. Parties are never created automatically.</p>
</div>

<div id="error-container" class="error-message"></div>
<div id="success-container" class="error-message"></div>

<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table align-middle" id="unmatchedTable">
                <thead>
                    <tr>
                        <th>Source</th>
                        <th>Identifier</th>
                        <th>Name in file</th>
                        <th>Company / date</th>
                        <th>Match to party</th>
                    </tr>
                </thead>
                <tbody>
                    <tr><td colspan="5" class="text-muted text-center">Loading…</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
const canResolveAlias = <?= $canResolve ? 'true' : 'false' ?>;
let partyOptions = [];

document.addEventListener('DOMContentLoaded', loadUnmatched);

function partySelectHtml() {
    return '<select class="form-select form-select-sm" name="party_id" required>' +
        '<option value="">Choose a party</option>' +
        partyOptions.map(party => `<option value="${Number(party.id)}">${escapeHtml(party.name)}</option>`).join('') +
        '</select>';
}

async function loadPartyOptions() {
    if (!canResolveAlias || partyOptions.length) return;
    const response = await fetch('/api/parties');
    const result = await response.json();
    if (!result.success) throw new Error(result.error || 'Could not load parties');
    partyOptions = (result.data || []).slice().sort((a, b) => String(a.name).localeCompare(String(b.name)));
}

async function loadUnmatched() {
    try {
        await loadPartyOptions();
        const response = await apiCall('/api/data-feeds/unmatched');
        const items = response.data || [];
        const tbody = document.querySelector('#unmatchedTable tbody');
        if (items.length === 0) {
            tbody.innerHTML = '<tr><td colspan="5" class="text-muted text-center">Nothing waiting. Every uploaded name has been resolved or no files are pending.</td></tr>';
            return;
        }
        tbody.innerHTML = items.map((item, i) => `<tr>
            <td>${escapeHtml(item.source_system)}</td>
            <td><code>${escapeHtml(item.source_identifier)}</code></td>
            <td>${escapeHtml(item.party_name || item.party_code || '')}</td>
            <td>${escapeHtml(item.company_name)} · ${escapeHtml(item.business_date)} · run #${item.run_id}</td>
            <td>
                ${canResolveAlias ? `<form class="d-flex gap-2 alias-form" data-index="${i}">
                    ${partySelectHtml()}
                    <button class="btn btn-sm btn-primary" type="submit">Save match</button>
                </form>` : '<span class="text-muted">Accounts or CRM must match this party.</span>'}
            </td>
        </tr>`).join('');
        window.__unmatched = items;
        document.querySelectorAll('.alias-form').forEach(form => {
            form.addEventListener('submit', submitAlias);
        });
    } catch (e) {
        showError(e.message);
    }
}

async function submitAlias(e) {
    e.preventDefault();
    const index = parseInt(e.target.getAttribute('data-index'), 10);
    const item = (window.__unmatched || [])[index];
    const partyId = parseInt(e.target.party_id.value, 10);
    if (!partyId) {
        showError('Choose a party.');
        return;
    }
    try {
        await apiCall('/api/data-feeds/aliases', {
            method: 'POST',
            body: JSON.stringify({
                source_system: item.source_system,
                source_identifier: item.source_identifier,
                party_id: partyId
            })
        });
        showSuccess('Match saved. Matching rows will be checked again.');
        loadUnmatched();
    } catch (err) {
        showError(err.message);
    }
}
</script>
