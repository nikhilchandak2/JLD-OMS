<?php
$reminderCompany = (string)($reminder_default_company ?? '');
$activeCompanyName = (string)($active_company['name'] ?? '');
$canRunReminders = $reminderCompany !== '';
?>
<?php include __DIR__ . '/../partials/accounts-nav.php'; ?>
<div class="page-header">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
        <div>
            <h1 class="page-title"><i class="bi bi-envelope-check me-2"></i>Email & WhatsApp Reminders</h1>
            <p class="page-subtitle mb-0">Upload the Busy Bills Receivable CSV and click Run reminders. OMS sends email and WhatsApp, then prepares the delivery report.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="/admin/reminders/reports" class="btn btn-outline-primary">Delivery reports</a>
            <a href="/admin/outstanding" class="btn btn-outline-secondary">Back to outstanding</a>
        </div>
    </div>
</div>

<div id="error-container" class="alert alert-danger" style="display:none; white-space: pre-wrap;"></div>
<div id="success-container" class="alert alert-success" style="display:none;"></div>
<?php if (!$canRunReminders): ?>
<div class="alert alert-warning">
    Payment reminders use the header company switcher. Switch to JLD Minerals or Jaichand Lal Daga in the header<?= $activeCompanyName !== '' ? '. Reminders are not set up for ' . htmlspecialchars($activeCompanyName) : '' ?>.
</div>
<?php else: ?>
<p class="mb-3">Reminders will use <strong><?= htmlspecialchars($activeCompanyName !== '' ? $activeCompanyName : 'the company selected in the header') ?></strong>, the same company as the header switcher.</p>
<?php endif; ?>
<input type="hidden" id="reminderCompany" value="<?= htmlspecialchars($reminderCompany) ?>">

<div class="card mb-3" id="setupCard">
    <div class="card-header"><i class="bi bi-hdd-network me-2"></i>OMS reminder setup</div>
    <div class="card-body">
        <div id="setupStatus" class="small text-muted">Checking reminder setup…</div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header"><i class="bi bi-people me-2"></i>Update customer contacts (optional)</div>
    <div class="card-body">
        <p class="text-muted mb-3">Upload <strong>master_contacts.csv</strong> only when emails or mobile numbers change. OMS uses the saved contacts for that company.</p>
        <div class="mb-3">
            <label for="contactsFile" class="form-label">Contacts CSV</label>
            <input type="file" class="form-control" id="contactsFile" accept=".csv,text/csv,text/plain" <?= $canRunReminders ? '' : 'disabled' ?>>
        </div>
        <button type="button" class="btn btn-outline-primary" id="btnUploadContacts" disabled>
            <i class="bi bi-upload me-1"></i> Save contacts
        </button>
    </div>
</div>

<div class="card">
    <div class="card-header"><i class="bi bi-file-earmark-spreadsheet me-2"></i>Upload CSV and run reminders</div>
    <div class="card-body">
        <p class="text-muted mb-3">Upload a <strong>Busy Bills Receivable export CSV</strong>. After you click Run reminders, OMS processes the file on the server.</p>
        <div class="mb-3">
            <label for="csvFile" class="form-label">Select CSV file</label>
            <input type="file" class="form-control" id="csvFile" accept=".csv,text/csv,text/plain" <?= $canRunReminders ? '' : 'disabled' ?>>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-primary" id="btnRunWithCsv" disabled>
                <i class="bi bi-play-circle me-1"></i> Run reminders
            </button>
            <a class="btn btn-outline-primary d-none" id="btnOpenReport" href="#" target="_blank" rel="noopener">
                <i class="bi bi-box-arrow-up-right me-1"></i> Open delivery report
            </a>
            <a class="btn btn-outline-success d-none" id="btnDownloadReport" href="#" target="_blank">
                <i class="bi bi-download me-1"></i> Download delivery report
            </a>
        </div>
    </div>
</div>

<div class="card mt-3" id="outputCard" style="display:none;">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-terminal me-2"></i>Send status</span>
        <span class="badge bg-secondary" id="outputStatus">Running…</span>
    </div>
    <div class="card-body">
        <pre id="outputText" class="bg-dark text-light p-3 rounded small mb-0" style="max-height: 400px; overflow: auto; white-space: pre-wrap; word-break: break-all;"></pre>
    </div>
</div>

<script>
(function() {
    const outputCard = document.getElementById('outputCard');
    const outputText = document.getElementById('outputText');
    const outputStatus = document.getElementById('outputStatus');
    const errEl = document.getElementById('error-container');
    const successEl = document.getElementById('success-container');
    const csvInput = document.getElementById('csvFile');
    const contactsInput = document.getElementById('contactsFile');
    const btnRunWithCsv = document.getElementById('btnRunWithCsv');
    const btnUploadContacts = document.getElementById('btnUploadContacts');
    const btnOpenReport = document.getElementById('btnOpenReport');
    const btnDownloadReport = document.getElementById('btnDownloadReport');
    const setupStatus = document.getElementById('setupStatus');
    let currentJobId = null;
    let pollTimer = null;

    csvInput.addEventListener('change', function() {
        btnRunWithCsv.disabled = !this.files || this.files.length === 0;
    });
    contactsInput.addEventListener('change', function() {
        btnUploadContacts.disabled = !this.files || this.files.length === 0;
    });

    function csrfHeaders() {
        return { 'X-CSRF-Token': typeof csrfToken !== 'undefined' ? csrfToken : '' };
    }

    function getSelectedCompany() {
        const el = document.getElementById('reminderCompany');
        return el ? (el.value || el.getAttribute('value') || '') : '';
    }

    function showJob(job) {
        outputCard.style.display = 'block';
        const st = job.status || 'pending';
        btnOpenReport.classList.add('d-none');
        btnDownloadReport.classList.add('d-none');
        if (st === 'pending') {
            outputStatus.textContent = 'Queued';
            outputStatus.className = 'badge bg-secondary';
            outputText.textContent = 'OMS has received the file and is starting reminders…';
        } else if (st === 'running') {
            outputStatus.textContent = 'Running';
            outputStatus.className = 'badge bg-primary';
            outputText.textContent = job.output || 'OMS is sending reminders. This can take several minutes.';
        } else if (st === 'completed') {
            outputStatus.textContent = 'Completed';
            outputStatus.className = 'badge bg-success';
            successEl.textContent = 'Reminders finished. Download the delivery report for email and WhatsApp status.';
            successEl.style.display = 'block';
            outputText.textContent = job.output || '(no output)';
            if (job.report_available && job.report_url) {
                btnOpenReport.href = job.report_url.replace('?download=1', '');
                btnOpenReport.classList.remove('d-none');
                btnDownloadReport.href = job.report_url;
                btnDownloadReport.classList.remove('d-none');
            }
        } else if (st === 'failed') {
            outputStatus.textContent = 'Failed';
            outputStatus.className = 'badge bg-danger';
            errEl.textContent = 'Reminders job failed.';
            errEl.style.display = 'block';
            outputText.textContent = job.output || '(no output)';
            if (job.report_available && job.report_url) {
                btnOpenReport.href = job.report_url.replace('?download=1', '');
                btnOpenReport.classList.remove('d-none');
                btnDownloadReport.href = job.report_url;
                btnDownloadReport.classList.remove('d-none');
            }
        } else {
            outputStatus.textContent = st;
            outputStatus.className = 'badge bg-secondary';
            outputText.textContent = job.output || '(no output)';
        }
    }

    function setRunning(btn) {
        errEl.style.display = 'none';
        successEl.style.display = 'none';
        outputCard.style.display = 'block';
        outputText.textContent = 'Submitting…';
        outputStatus.textContent = 'Running…';
        outputStatus.className = 'badge bg-secondary';
        btn.disabled = true;
        btnOpenReport.classList.add('d-none');
        btnDownloadReport.classList.add('d-none');
    }

    async function loadSetup() {
        try {
            const r = await fetch('/api/reminders/setup', { headers: csrfHeaders() });
            const data = await r.json();
            if (!data.success) {
                setupStatus.textContent = data.error || 'Could not check setup.';
                return;
            }
            const selected = getSelectedCompany();
            const companies = (data.companies || []).filter(function(c) {
                return selected && c.id === selected;
            });
            const lines = companies.map(function(c) {
                const bits = [];
                bits.push(c.script_found ? 'script ready' : 'script missing');
                bits.push(c.config_found ? 'config ready' : 'config missing');
                bits.push(c.contacts_found ? 'contacts ready' : 'contacts missing');
                bits.push(c.whatsapp_enabled === false ? 'WhatsApp OFF' : 'WhatsApp ON');
                return '<div><strong>' + c.label + ':</strong> ' + bits.join(' · ') + '</div>';
            });
            setupStatus.innerHTML = lines.join('') || (selected ? 'No reminder setup for this company.' : 'Switch to JLD Minerals or Jaichand Lal Daga in the header.');
        } catch (e) {
            setupStatus.textContent = 'Could not check setup.';
        }
    }

    btnUploadContacts.addEventListener('click', async function() {
        const company = getSelectedCompany();
        if (!company) {
            errEl.textContent = 'Switch to JLD Minerals or Jaichand Lal Daga in the header.';
            errEl.style.display = 'block';
            return;
        }
        if (!contactsInput.files || contactsInput.files.length === 0) return;
        const btn = this;
        btn.disabled = true;
        errEl.style.display = 'none';
        successEl.style.display = 'none';
        try {
            const form = new FormData();
            form.append('company', company);
            form.append('contacts', contactsInput.files[0]);
            const r = await fetch('/api/reminders/contacts', {
                method: 'POST',
                headers: csrfHeaders(),
                body: form
            });
            const data = await r.json().catch(function() { return { success: false, error: 'Invalid response' }; });
            if (!data.success) {
                errEl.textContent = data.error || 'Could not save contacts.';
                errEl.style.display = 'block';
            } else {
                successEl.textContent = data.message || 'Contacts updated.';
                successEl.style.display = 'block';
                contactsInput.value = '';
                loadSetup();
            }
        } catch (e) {
            errEl.textContent = e.message || 'Could not save contacts.';
            errEl.style.display = 'block';
        }
        btn.disabled = !contactsInput.files || contactsInput.files.length === 0;
    });

    btnRunWithCsv.addEventListener('click', async function() {
        if (!csvInput.files || csvInput.files.length === 0) return;
        const company = getSelectedCompany();
        if (!company) {
            errEl.textContent = 'Switch to JLD Minerals or Jaichand Lal Daga in the header.';
            errEl.style.display = 'block';
            return;
        }
        const btn = this;
        setRunning(btn);
        try {
            const form = new FormData();
            form.append('csv', csvInput.files[0]);
            form.append('company', company);
            const r = await fetch('/api/reminders/jobs', {
                method: 'POST',
                headers: csrfHeaders(),
                body: form
            });
            const data = await r.json().catch(function() { return { success: false, error: 'Invalid response' }; });
            if (!data.success || !data.job) {
                outputStatus.textContent = 'Failed';
                outputStatus.className = 'badge bg-danger';
                errEl.textContent = data.error || 'Could not start reminders.';
                errEl.style.display = 'block';
                outputText.textContent = data.error || 'Could not start reminders.';
                btn.disabled = false;
                return;
            }
            currentJobId = data.job.id;
            csvInput.value = '';
            showJob(data.job);

            if (pollTimer) clearInterval(pollTimer);
            pollTimer = setInterval(async function() {
                if (!currentJobId) return;
                const rr = await fetch('/api/reminders/jobs/' + encodeURIComponent(currentJobId), {
                    headers: csrfHeaders(),
                });
                const st = await rr.json().catch(function() { return null; });
                if (!st || !st.success || !st.job) return;
                showJob(st.job);
                if (st.job.status === 'completed' || st.job.status === 'failed') {
                    clearInterval(pollTimer);
                    pollTimer = null;
                    btn.disabled = false;
                }
            }, 2000);
            return;
        } catch (e) {
            outputStatus.textContent = 'Error';
            outputStatus.className = 'badge bg-danger';
            outputText.textContent = e.message || 'Request failed';
            errEl.textContent = e.message || 'Failed to run reminders';
            errEl.style.display = 'block';
        }
        btn.disabled = false;
    });

    loadSetup();
})();
</script>
