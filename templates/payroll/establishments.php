<div class="page-header">
    <h1 class="page-title"><i class="bi bi-building me-2"></i>Establishments</h1>
    <p class="page-subtitle mb-0">Legal form and factory / mine / commercial type drive PF, ESI, and gratuity. DA % is applied to Basic when an employee’s DA is left blank. Entering a PF or ESI code marks the establishment as registered.</p>
</div>
<?php include __DIR__ . '/_nav.php'; ?>
<div id="error-container" class="error-message"></div>
<div id="success-container" class="alert alert-success" style="display:none;"></div>

<form id="establishmentForm" class="card">
    <div class="card-body row g-3">
        <div class="col-md-4">
            <label class="form-label" for="eLegal">Legal form</label>
            <select class="form-select" id="eLegal">
                <option value="proprietorship">Proprietorship</option>
                <option value="partnership">Partnership</option>
                <option value="company">Company</option>
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label" for="eType">Establishment type</label>
            <select class="form-select" id="eType">
                <option value="commercial">Commercial / office</option>
                <option value="factory">Factory</option>
                <option value="mine">Mine</option>
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label" for="eState">State</label>
            <input class="form-control" id="eState" value="RJ" readonly>
        </div>
        <div class="col-md-4">
            <label class="form-label" for="ePfCode">PF establishment code</label>
            <input class="form-control" id="ePfCode">
        </div>
        <div class="col-md-4">
            <label class="form-label" for="eEsiCode">ESI code</label>
            <input class="form-control" id="eEsiCode">
        </div>
        <div class="col-md-4">
            <label class="form-label" for="eDaMode">DA policy</label>
            <select class="form-select" id="eDaMode">
                <option value="percent">Percent of basic</option>
                <option value="fixed">Fixed monthly amount</option>
                <option value="min_wage">Rajasthan minimum-wage DA row</option>
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label" for="eDaPct">DA %</label>
            <input type="number" class="form-control" id="eDaPct" step="0.01" value="0">
        </div>
        <div class="col-md-4">
            <label class="form-label" for="eDaAmt">DA amount</label>
            <input type="number" class="form-control" id="eDaAmt" step="0.01" value="0">
        </div>
        <div class="col-md-4">
            <label class="form-label" for="eMw">Minimum-wage industry</label>
            <select class="form-select" id="eMw">
                <option value="commercial">Commercial</option>
                <option value="factory">Factory</option>
                <option value="mining">Mining / quarrying</option>
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label" for="eBonus">Bonus %</label>
            <input type="number" class="form-control" id="eBonus" step="0.01" value="8.33">
        </div>
        <div class="col-md-8 d-flex flex-wrap gap-4 align-items-end pb-2">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" id="ePfReg">
                <label class="form-check-label" for="ePfReg">PF registered (once covered, stays covered)</label>
            </div>
            <div class="form-check">
                <input class="form-check-input" type="checkbox" id="eEsiReg">
                <label class="form-check-label" for="eEsiReg">ESI registered</label>
            </div>
            <div class="form-check">
                <input class="form-check-input" type="checkbox" id="eGratReg">
                <label class="form-check-label" for="eGratReg">Gratuity covered</label>
            </div>
            <div class="form-check">
                <input class="form-check-input" type="checkbox" id="eEsiOverride">
                <label class="form-check-label" for="eEsiOverride">Mine office ESI override</label>
            </div>
            <div class="form-check">
                <input class="form-check-input" type="checkbox" id="eBonusAnnual">
                <label class="form-check-label" for="eBonusAnnual">Bonus annual only (accrue, do not pay monthly)</label>
            </div>
        </div>
        <div class="col-12">
            <label class="form-label" for="eNotes">Notes</label>
            <textarea class="form-control" id="eNotes" rows="2"></textarea>
        </div>
        <div class="col-12">
            <button type="submit" class="btn btn-primary">Save establishment</button>
        </div>
    </div>
</form>
<script>window.PAYROLL_PAGE = 'establishments';</script>
<script src="/js/payroll.js"></script>
