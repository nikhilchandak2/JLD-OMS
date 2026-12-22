<?php $canAddProduct = in_array($user['role'] ?? '', ['admin', 'entry'], true); ?>
<style>
.new-order-section {
    border: none;
    border-radius: 0.75rem;
    box-shadow: 0 1px 3px rgba(43, 35, 94, 0.08);
    overflow: hidden;
}
.new-order-section .card-header {
    background: var(--jld-white);
    border-bottom: 1px solid var(--jld-border);
    font-weight: 600;
    color: var(--jld-primary);
}
.new-order-summary {
    border: 1px solid var(--jld-border);
    border-radius: 0.75rem;
    box-shadow: 0 4px 16px rgba(43, 35, 94, 0.08);
}
.new-order-summary .summary-row {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 0.75rem;
    padding: .48rem 0;
    border-bottom: 1px solid var(--jld-border);
}
.new-order-summary .summary-row:last-child {
    border-bottom: none;
}
.new-order-summary .summary-label {
    font-size: .875rem;
    color: var(--jld-dark-gray);
}
.new-order-summary .summary-value {
    font-weight: 600;
    color: var(--jld-primary);
    text-align: right;
    overflow-wrap: anywhere;
    font-size: .9rem;
}
#newOrderForm .card-body { padding: 1.1rem 1.25rem; }
#newOrderForm .form-label { font-size: .9rem; }
#newOrderForm .field-with-action :is(select, .select2-container) { min-width: 0; flex: 1; }
#newOrderForm .btn-check:checked + .btn {
    background: var(--jld-primary);
    border-color: var(--jld-primary);
    color: white;
}
.new-order-summary .card-header { background: var(--oms-tint); }
#summaryGrades > div { padding: .55rem 0; border-bottom: 1px solid var(--jld-border); overflow-wrap: anywhere; }
#summaryGrades small { display: block; color: var(--jld-dark-gray); }
.extra-grade-row { border-top: 1px solid var(--jld-border); padding-top: .5rem; }
@media (min-width: 992px) {
    #newOrderForm .new-order-summary {
        position: sticky;
        top: calc(var(--oms-header) + 1rem);
        max-height: calc(100dvh - var(--oms-header) - 2rem);
        overflow-y: auto;
    }
}
@media (max-width: 575.98px) {
    #newOrderForm .card-body { padding: .875rem; }
    #newOrderForm .btn-group { width: 100%; }
    #newOrderForm .btn-group .btn { padding-inline: .35rem; font-size: .85rem; }
}
.recurring-toggle-card {
    border: 1px solid var(--jld-border);
    border-radius: 0.5rem;
    padding: 1rem 1.25rem;
    background: #fafbfc;
    transition: border-color 0.2s, background 0.2s;
}
.recurring-toggle-card.active {
    border-color: var(--jld-primary);
    background: rgba(43, 35, 94, 0.03);
}
.field-with-action .btn-add {
    flex-shrink: 0;
    width: 42px;
    height: 42px;
    padding: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}
</style>

<!-- Page Header -->
<div class="page-header">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3">
        <div>
            <h1 class="page-title mb-1">
                New order
            </h1>
            <p class="page-subtitle mb-0">
                <?php if (!empty($active_company['name'])): ?>
                <?= htmlspecialchars($active_company['name']) ?> · Required fields are marked *
                <?php else: ?>
                Select a company from the header before creating an order
                <?php endif; ?>
            </p>
            <ol class="small text-muted mb-0 mt-2 ps-3">
                <li>Customer and quantity</li>
                <li>Dates and delivery</li>
                <li>Order amount and credit check</li>
                <li>Review, then create</li>
            </ol>
        </div>
        <a href="/orders" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Back to Orders
        </a>
    </div>
</div>

<div id="error-container" class="error-message"></div>
<div id="success-container" class="error-message"></div>
<div id="orderFormLoading" class="mb-3" role="status">Loading parties and products…</div>
<button id="retryForm" type="button" class="btn btn-outline-primary mb-3" onclick="loadFormData()" hidden>Retry loading lists</button>
<section id="captureReceipt" class="card p-4" tabindex="-1" hidden>
    <h2 class="h5 text-primary" id="receiptTitle"></h2>
    <p id="receiptStatus" role="status"></p>
    <div class="d-flex gap-2 flex-wrap" id="receiptLinks"></div>
    <div class="d-flex gap-2 flex-wrap mt-3">
        <a href="/orders/new" class="btn btn-outline-primary">New order</a>
        <a href="/orders" class="btn btn-outline-secondary">All orders</a>
    </div>
</section>

<form id="newOrderForm" hidden>
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
    <input type="hidden" id="companyId" name="company_id" value="<?= (int)($active_company['id'] ?? 0) ?>">

    <div class="row g-4">
        <!-- Main form -->
        <div class="col-lg-8">
            <!-- Customer & Product -->
            <div class="card new-order-section mb-4">
                <div class="card-header py-3">
                    1. Customer and grades
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="partyId" class="form-label">Delivery party <span class="text-danger">*</span></label>
                            <div class="d-flex gap-2 field-with-action">
                                <select class="form-select searchable-select" id="partyId" name="party_id" required>
                                    <option value="">Select party…</option>
                                </select>
                                <button type="button" class="btn btn-outline-primary btn-add" onclick="openQuickAddModal('party')" title="Add party">
                                    <i class="bi bi-plus-lg"></i>
                                </button>
                            </div>
                            <div class="form-text" id="prefillStatus" role="status"></div>
                        </div>
                        <div class="col-md-6">
                            <label for="productId" class="form-label">Product <span class="text-danger">*</span></label>
                            <div class="d-flex gap-2 field-with-action">
                                <select class="form-select searchable-select" id="productId" name="product_id" required>
                                    <option value="">Select product…</option>
                                </select>
                                <?php if ($canAddProduct): ?>
                                <button type="button" class="btn btn-outline-primary btn-add" onclick="openQuickAddModal('product')" title="Add product">
                                    <i class="bi bi-plus-lg"></i>
                                </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="mt-3 pt-3 border-top">
                        <div class="btn-group" role="group" aria-label="Enter quantity in">
                            <input type="radio" class="btn-check" name="order_qty_mode" id="qtyModeTrucks" value="trucks" checked>
                            <label class="btn btn-outline-primary" for="qtyModeTrucks"><i class="bi bi-truck me-1"></i> Trucks</label>
                            <input type="radio" class="btn-check" name="order_qty_mode" id="qtyModeWeight" value="weight">
                            <label class="btn btn-outline-primary" for="qtyModeWeight"><i class="bi bi-speedometer2 me-1"></i> Weight (MT)</label>
                        </div>
                    </div>
                    <div class="row g-3 align-items-end mt-0">
                        <div class="col-sm-6" id="trucksQtyGroup">
                            <label for="orderQty" class="form-label">Number of trucks <span class="text-danger">*</span></label>
                            <input type="number" class="form-control" id="orderQty" name="order_qty_trucks" min="1" placeholder="e.g. 2">
                        </div>
                        <div class="col-sm-6" id="weightQtyGroup" style="display: none;">
                            <label for="orderWeight" class="form-label">Weight (MT) <span class="text-danger">*</span></label>
                            <input type="number" class="form-control" id="orderWeight" name="order_weight_tons" step="0.001" min="0.001" placeholder="e.g. 80">
                        </div>
                        <div class="col-sm-6">
                            <label for="tonsPerTruck" class="form-label">Capacity per truck (MT) · All grades *</label>
                            <input type="number" class="form-control" id="tonsPerTruck" name="tons_per_truck" value="40" step="0.01" min="1" required>
                        </div>
                    </div>
                    <div class="form-text" id="qtyPreview" aria-live="polite"></div>
                    <details class="mt-3" id="moreOrderOptions">
                        <summary class="small fw-semibold">Optional: extra grades, billing party or deal</summary>
                        <div class="mt-3">
                            <div id="billingToggleCard">
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" id="billToOtherParty" name="bill_to_other_party">
                                    <label class="form-check-label" for="billToOtherParty">
                                        Bill to another party
                                    </label>
                                </div>
                            </div>
                            <div class="mt-3" id="billingPartyOptions" style="display: none;">
                                <label for="billingPartyId" class="form-label">Billing party <span class="text-danger">*</span></label>
                                <select class="form-select searchable-select" id="billingPartyId" name="billing_party_id">
                                    <option value="">Select billing party…</option>
                                </select>
                            </div>
                            <div id="dealOptions" class="mt-3" hidden>
                                <label for="linkedDealId" class="form-label">Link an open deal (optional)</label>
                                <select class="form-select" id="linkedDealId" name="deal_id">
                                    <option value="">No deal — repeat order</option>
                                </select>
                            </div>
                            <div class="mt-3" id="extraGrades"></div>
                            <button type="button" class="btn btn-outline-secondary btn-sm mt-2" id="btnAddGrade">
                                <i class="bi bi-plus-lg"></i> Add another grade
                            </button>
                            <div class="form-text" id="gradeHelp" hidden>Each grade creates a separate order with the same delivery settings.</div>
                        </div>
                    </details>
                </div>
            </div>

            <!-- Schedule & priority -->
            <div class="card new-order-section mb-4">
                <div class="card-header py-3">
                    2. Dates and delivery
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="orderDate" class="form-label">Order Date <span class="text-danger">*</span></label>
                            <input type="date" class="form-control" id="orderDate" name="order_date" required value="<?= date('Y-m-d') ?>">
                        </div>
                        <div class="col-md-6">
                            <label for="priority" class="form-label">Priority <span class="text-danger">*</span></label>
                            <select class="form-select" id="priority" name="priority" required>
                                <option value="normal" selected>Normal</option>
                                <option value="urgent">Urgent</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-label mt-3">Delivery type</div>
                    <div class="btn-group flex-wrap mb-3" role="group" aria-label="Delivery type">
                        <input type="radio" class="btn-check" name="delivery_type" id="deliveryTypeNone" value="none" checked>
                        <label class="btn btn-outline-primary" for="deliveryTypeNone">As needed</label>
                        <input type="radio" class="btn-check" name="delivery_type" id="deliveryTypeScheduled" value="scheduled">
                        <label class="btn btn-outline-primary" for="deliveryTypeScheduled"><i class="bi bi-calendar-event me-1"></i> Scheduled</label>
                        <input type="radio" class="btn-check" name="delivery_type" id="deliveryTypeRecurring" value="recurring">
                        <label class="btn btn-outline-primary" for="deliveryTypeRecurring"><i class="bi bi-arrow-repeat me-1"></i> Recurring</label>
                    </div>

                    <div id="scheduleDispatchOptions" style="display: none;">
                        <div class="recurring-toggle-card active mb-0">
                            <label for="scheduledDispatchDate" class="form-label">Scheduled dispatch date <span class="text-danger">*</span></label>
                            <input type="date" class="form-control" id="scheduledDispatchDate" name="scheduled_dispatch_date">
                            <div class="form-text">Planned date for the first dispatch</div>
                        </div>
                    </div>

                    <div id="recurringOptions" style="display: none;">
                        <div class="recurring-toggle-card active">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label for="trucksPerDelivery" class="form-label">Trucks per delivery</label>
                                    <input type="number" class="form-control" id="trucksPerDelivery" name="trucks_per_delivery" min="1" placeholder="e.g. 2">
                                </div>
                                <div class="col-md-4">
                                    <label for="deliveryFrequency" class="form-label">Frequency (days)</label>
                                    <input type="number" class="form-control" id="deliveryFrequency" name="delivery_frequency_days" min="1" placeholder="e.g. 7">
                                </div>
                                <div class="col-md-4">
                                    <label for="totalDeliveries" class="form-label">Deliveries (first grade)</label>
                                    <input type="number" class="form-control bg-light" id="totalDeliveries" name="total_deliveries" readonly>
                                </div>
                            </div>
                            <div class="alert alert-info mt-3 mb-0" id="deliveryPreview" style="display: none;">
                                <strong class="d-block mb-2"><i class="bi bi-calendar-week me-1"></i> Schedule preview</strong>
                                <div id="schedulePreview"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="card new-order-section mb-4">
                <div class="card-header py-3">3. Order amount and credit</div>
                <div class="card-body">
                    <label for="proposedOrderValue" class="form-label">Order amount (₹) *</label>
                    <input type="number" class="form-control" id="proposedOrderValue" name="proposed_order_value" min="0.01" max="999999999999.99" step="0.01" placeholder="Filled from quantity × last rate" aria-describedby="estimateHelp" required>
                    <div class="form-text" id="estimateHelp" aria-live="polite"></div>
                    <button type="button" class="btn btn-link btn-sm p-0" id="useSuggestedEstimate" hidden>Use calculated amount</button>
                    <div class="mt-2">
                        <?php $feedKey = 'ledger'; $mode = 'group'; include __DIR__ . '/partials/data-as-of-banner.php'; ?>
                    </div>
                    <div id="creditStatusPanel" role="status" style="display: none;"></div>
                    <div id="reasonOptions" class="mt-3" hidden>
                        <label for="repReason" class="form-label">Reason for exceeding the credit limit *</label>
                        <textarea class="form-control" id="repReason" name="rep_reason" rows="2" maxlength="500" placeholder="Explain why the order should proceed"></textarea>
                    </div>
                    <div class="form-check mt-3">
                        <input type="checkbox" class="form-check-input" id="estimateConfirmed" name="estimate_confirmed" value="1" required>
                        <label class="form-check-label" for="estimateConfirmed">I confirm this order amount and the quantities.</label>
                    </div>
                </div>
            </div>
        </div>

        <!-- Summary sidebar -->
        <div class="col-lg-4">
            <div class="card new-order-summary">
                <div class="card-header py-3">
                    <h2 class="h6 mb-0">4. Review order</h2>
                </div>
                <div class="card-body">
                    <div class="summary-row">
                        <span class="summary-label">Company</span>
                        <span class="summary-value" id="summaryCompany"><?= htmlspecialchars($active_company['name'] ?? '—') ?></span>
                    </div>
                    <div class="summary-row">
                        <span class="summary-label">Delivery party</span>
                        <span class="summary-value" id="summaryParty">—</span>
                    </div>
                    <div id="summaryGrades"></div>
                    <div class="summary-row">
                        <span class="summary-label">Total quantity</span>
                        <span class="summary-value" id="summaryQty">—</span>
                    </div>
                    <div class="summary-row">
                        <span class="summary-label">Order Date</span>
                        <span class="summary-value" id="summaryDate"><?= date('d/m/Y') ?></span>
                    </div>
                    <div class="summary-row">
                        <span class="summary-label">Priority</span>
                        <span class="summary-value" id="summaryPriority">Normal</span>
                    </div>
                    <div class="summary-row">
                        <span class="summary-label">Billing</span>
                        <span class="summary-value" id="summaryBilling">Same as party</span>
                    </div>
                    <div class="summary-row">
                        <span class="summary-label">Delivery</span>
                        <span class="summary-value" id="summaryDeliveryType">As needed</span>
                    </div>
                    <div class="summary-row" id="summaryScheduledRow" style="display: none;">
                        <span class="summary-label">Scheduled dispatch</span>
                        <span class="summary-value" id="summaryScheduledDispatch">—</span>
                    </div>
                    <div class="summary-row" id="summaryRecurringRow" style="display: none;">
                        <span class="summary-label">Recurring</span>
                        <span class="summary-value" id="summaryRecurring">—</span>
                    </div>

                    <div class="summary-row">
                        <span class="summary-label">Estimate</span>
                        <span class="summary-value" id="summaryEstimate">—</span>
                    </div>
                    <div id="captureError" class="alert alert-danger mt-2 p-2 small" role="alert" tabindex="-1" hidden></div>
                    <div class="d-grid gap-2 mt-3">
                        <button type="submit" class="btn btn-primary btn-lg" id="submitBtn">
                            <span class="spinner-border spinner-border-sm d-none" id="submitSpinner"></span>
                            <span id="submitLabel">Create order</span>
                        </button>
                        <button type="button" class="btn btn-outline-secondary" onclick="window.location.href='/orders'">
                            Cancel
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>

<!-- Quick Add Modals -->
<!-- Party Quick Add Modal -->
<div class="modal fade" id="quickAddPartyModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Quick Add Party</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="quickAddPartyForm">
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="quickPartyName" class="form-label">Party Name *</label>
                        <input type="text" class="form-control" id="quickPartyName" name="name" required>
                    </div>
                    <div class="mb-3">
                        <label for="quickContactPerson" class="form-label">Contact Person</label>
                        <input type="text" class="form-control" id="quickContactPerson" name="contact_person">
                    </div>
                    <div class="mb-3">
                        <label for="quickGstNumber" class="form-label">GST No.</label>
                        <input type="text" class="form-control text-uppercase" id="quickGstNumber" name="gst_number" maxlength="15" placeholder="15-character GSTIN">
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="quickPhone" class="form-label">Phone</label>
                                <input type="tel" class="form-control" id="quickPhone" name="phone">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="quickEmail" class="form-label">Email</label>
                                <input type="email" class="form-control" id="quickEmail" name="email">
                            </div>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="quickAddress" class="form-label">Address</label>
                        <textarea class="form-control" id="quickAddress" name="address" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add Party</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Product Quick Add Modal -->
<div class="modal fade" id="quickAddProductModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Quick Add Product</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="quickAddProductForm">
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="quickProductCode" class="form-label">Product Code *</label>
                        <input type="text" class="form-control" id="quickProductCode" name="code" required placeholder="e.g., PROD-001">
                    </div>
                    <div class="mb-3">
                        <label for="quickProductName" class="form-label">Product Name *</label>
                        <input type="text" class="form-control" id="quickProductName" name="name" required placeholder="e.g., Portland Cement">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add Product</button>
                </div>
            </form>
        </div>
    </div>
</div>


<script src="/js/direct-order-credit.js?v=4b"></script>
<script>
let directOrderCredit;

// Each grade is saved as its own order. Round trucks up per line, never on the combined weight.
function orderPlan(lines) {
    return lines.map(line => {
        const capacity = line.tons_per_truck;
        const byWeight = line.order_qty_mode === 'weight';
        const trucks = byWeight ? Math.ceil(line.order_weight_tons / capacity) : line.order_qty_trucks;
        const mt = byWeight ? line.order_weight_tons : trucks * capacity;
        if (!(capacity >= 1 && mt > 0 && trucks > 0 && Number.isSafeInteger(trucks))) return null;
        return { trucks, mt: Number(mt.toFixed(3)) };
    });
}

function quantityText(trucks, mt) {
    return `${trucks} truck${trucks === 1 ? '' : 's'} · ${mt.toLocaleString('en-IN', { maximumFractionDigits: 3 })} MT`;
}

function updateOrderSummary() {
    if (!directOrderCredit) return;
    const partySelect = document.getElementById('partyId');
    document.getElementById('summaryParty').textContent = partySelect.value ? partySelect.selectedOptions[0].text : '—';
    const plan = orderPlan(directOrderCredit.readLines());
    const products = document.querySelectorAll('#productId, .extra-product');
    const gradeList = document.getElementById('summaryGrades');
    gradeList.replaceChildren();
    plan.forEach((line, index) => {
        const product = products[index];
        const item = document.createElement('div');
        item.textContent = product.value ? product.selectedOptions[0].text : `Grade ${index + 1} not selected`;
        const quantity = document.createElement('small');
        quantity.textContent = line ? quantityText(line.trucks, line.mt) : 'Enter quantity';
        item.append(quantity);
        gradeList.append(item);
    });
    document.getElementById('qtyPreview').textContent = plan[0] ? quantityText(plan[0].trucks, plan[0].mt) : '';
    document.getElementById('summaryQty').textContent = plan.every(Boolean)
        ? quantityText(plan.reduce((sum, row) => sum + row.trucks, 0), plan.reduce((sum, row) => sum + row.mt, 0))
        : '—';
    document.getElementById('gradeHelp').hidden = plan.length === 1;
    document.getElementById('submitLabel').textContent = plan.length === 1 ? 'Create order' : `Create ${plan.length} orders`;
    const estimate = document.getElementById('proposedOrderValue');
    document.getElementById('summaryEstimate').textContent = estimate.value && estimate.validity.valid
        ? `₹${formatMoney(estimate.value)}` : '—';
    document.getElementById('summaryDate').textContent = formatDate(document.getElementById('orderDate').value);

    const priority = document.getElementById('priority').value;
    document.getElementById('summaryPriority').innerHTML =
        priority === 'urgent'
            ? '<span class="badge bg-danger">Urgent</span>'
            : '<span class="badge bg-secondary">Normal</span>';

    const billToOther = document.getElementById('billToOtherParty').checked;
    const billingSelect = document.getElementById('billingPartyId');
    const billingText = billingSelect.selectedOptions[0]?.textContent?.trim() || '';
    document.getElementById('summaryBilling').textContent = billToOther
        ? (billingSelect.value ? billingText : 'Select billing party') : 'Same as delivery';

    const deliveryType = document.querySelector('input[name="delivery_type"]:checked')?.value || 'none';
    const summaryDelivery = document.getElementById('summaryDeliveryType');
    const summaryScheduledRow = document.getElementById('summaryScheduledRow');
    const summaryRecurringRow = document.getElementById('summaryRecurringRow');

    summaryScheduledRow.style.display = 'none';
    summaryRecurringRow.style.display = 'none';

    if (deliveryType === 'scheduled') {
        summaryDelivery.textContent = 'Scheduled';
        summaryScheduledRow.style.display = '';
        const schedDate = document.getElementById('scheduledDispatchDate').value;
        document.getElementById('summaryScheduledDispatch').textContent = schedDate
            ? formatDate(schedDate)
            : '—';
    } else if (deliveryType === 'recurring') {
        summaryDelivery.textContent = 'Recurring';
        summaryRecurringRow.style.display = '';
        updateDeliveryPreview(plan);
    } else {
        summaryDelivery.textContent = 'As needed';
    }
}

function formatMoney(value) {
    return Number(value || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

document.getElementById('btnAddGrade')?.addEventListener('click', function () {
    const wrap = document.getElementById('extraGrades');
    wrap.insertAdjacentHTML('beforeend', `<div class="extra-grade-row row g-2 align-items-end mb-2">
        <label class="col-md-5">Extra grade
            <select class="form-select extra-product" required>${document.getElementById('productId').innerHTML}</select></label>
        <label class="col-5 col-md-3">Unit
            <select class="form-select extra-unit"><option value="trucks">Trucks</option><option value="weight">MT</option></select></label>
        <label class="col-5 col-md-3">Quantity
            <input type="number" class="form-control extra-trucks" aria-label="Extra trucks" min="1">
            <input type="number" class="form-control extra-weight" aria-label="Extra weight in MT" step="0.001" min="0.001" hidden disabled></label>
        <div class="col-2 col-md-1"><button type="button" class="btn btn-outline-danger remove-grade px-2" aria-label="Remove grade">×</button></div>
    </div>`);
    const product = wrap.lastElementChild.querySelector('.extra-product');
    product.value = '';
    product.focus();
    const more = document.getElementById('moreOrderOptions');
    if (more) more.open = true;
    directOrderCredit.refresh();
});

async function loadFormData() {
    const form = document.getElementById('newOrderForm');
    const loading = document.getElementById('orderFormLoading');
    const retry = document.getElementById('retryForm');
    loading.hidden = false;
    retry.hidden = true;
    showError('');
    try {
        const defaultCompanyId = <?= (int)($active_company['id'] ?? 0) ?>;
        if (defaultCompanyId <= 0) {
            showError('Please select a company using the header switcher before creating an order.');
            return;
        }

        // A party selection can immediately prefill a product.
        const [partiesResponse, productsResponse] = await Promise.all([
            apiCall('/api/reports/parties'),
            apiCall('/api/reports/products')
        ]);
        const partySelect = document.getElementById('partyId');
        
        partySelect.innerHTML = '<option value="">Select party…</option>';
        partiesResponse.data.forEach((party) => {
            const option = document.createElement('option');
            option.value = String(party.id ?? '');
            option.textContent = String(party.name ?? '');
            partySelect.appendChild(option);
        });

        const billingSelect = document.getElementById('billingPartyId');
        billingSelect.innerHTML = '<option value="">Select billing party…</option>';
        partiesResponse.data.forEach((party) => {
            const option = document.createElement('option');
            option.value = String(party.id ?? '');
            option.textContent = String(party.name ?? '');
            billingSelect.appendChild(option);
        });
        
        // Load products
        const productSelect = document.getElementById('productId');
        
        productSelect.innerHTML = '<option value="">Select product…</option>';
        productsResponse.data.forEach((product) => {
            const option = document.createElement('option');
            option.value = String(product.id ?? '');
            option.textContent = String(product.name ?? '');
            productSelect.appendChild(option);
        });
        
        form.hidden = false;
        if (window.jQuery?.fn.select2) {
            $('.searchable-select').each(function () {
                $(this).select2({ theme: 'bootstrap-5', width: '100%', placeholder: this.options[0].text, allowClear: true });
            });
        }
        const requestedParty = new URLSearchParams(location.search).get('party_id');
        if (requestedParty && Array.from(partySelect.options).some(option => option.value === requestedParty)) {
            partySelect.value = requestedParty;
            if (window.jQuery) $('#partyId').trigger('change');
            else partySelect.dispatchEvent(new Event('change'));
        }
        updateOrderSummary();
    } catch (error) {
        form.hidden = true;
        retry.hidden = false;
        showError('Failed to load form data: ' + error.message);
    } finally {
        loading.hidden = true;
    }
}

// Quick Add Modal Functions
function openQuickAddModal(type) {
    if (type === 'party') {
        new bootstrap.Modal(document.getElementById('quickAddPartyModal')).show();
    } else if (type === 'product') {
        new bootstrap.Modal(document.getElementById('quickAddProductModal')).show();
    }
}

// Quick Add Party Form Handler
document.getElementById('quickAddPartyForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    
    const formData = new FormData(this);
    const data = {
        name: formData.get('name'),
        contact_person: formData.get('contact_person'),
        gst_number: String(formData.get('gst_number') || '').trim().toUpperCase(),
        phone: formData.get('phone'),
        email: formData.get('email'),
        address: formData.get('address') || '',
        is_active: true
    };
    
    try {
        const response = await fetch('/api/parties', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': csrfToken
            },
            body: JSON.stringify(data)
        });
        
        const result = await response.json();
        
        if (result.success) {
            // Add new option to select
            const partySelect = document.getElementById('partyId');
            const newOption = new Option(result.data.name, result.data.id, true, true);
            partySelect.add(newOption);
            document.getElementById('billingPartyId').add(new Option(result.data.name, result.data.id));
            
            // Refresh Select2 if available
            if (window.jQuery) $('#partyId').trigger('change');
            else partySelect.dispatchEvent(new Event('change'));
            
            // Close modal and reset form
            bootstrap.Modal.getInstance(document.getElementById('quickAddPartyModal')).hide();
            this.reset();
            
            showSuccess('Party added successfully!');
            updateOrderSummary();
        } else {
            showError(result.error || 'Error adding party');
        }
    } catch (error) {
        showError('Error adding party: ' + error.message);
    }
});

// Quick Add Product Form Handler
document.getElementById('quickAddProductForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    
    const formData = new FormData(this);
    const data = {
        code: formData.get('code'),
        name: formData.get('name'),
        is_active: true
    };
    
    try {
        const response = await fetch('/api/products', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': csrfToken
            },
            body: JSON.stringify(data)
        });
        
        const result = await response.json();
        
        if (result.success) {
            // Add new option to select
            const productSelect = document.getElementById('productId');
            const newOption = new Option(result.data.name, result.data.id, true, true);
            productSelect.add(newOption);
            document.querySelectorAll('.extra-product').forEach(select => select.add(new Option(result.data.name, result.data.id)));
            
            // Refresh Select2 if available
            if (window.jQuery) $('#productId').trigger('change');
            else productSelect.dispatchEvent(new Event('change'));
            
            // Close modal and reset form
            bootstrap.Modal.getInstance(document.getElementById('quickAddProductModal')).hide();
            this.reset();
            
            showSuccess('Product added successfully!');
            updateOrderSummary();
        } else {
            showError('Error adding product: ' + result.error);
        }
    } catch (error) {
        showError('Error adding product: ' + error.message);
    }
});

document.getElementById('newOrderForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    
    const submitBtn = document.getElementById('submitBtn');
    const submitSpinner = document.getElementById('submitSpinner');
    if (submitBtn.disabled || this.hidden) return;
    const errorBox = document.getElementById('captureError');
    errorBox.hidden = true;
    const formData = new FormData(this);
    
    // Show loading state
    submitBtn.disabled = true;
    submitSpinner.classList.remove('d-none');
    let submitted = false;
    let confirmed = false;
    try {
        const deliveryType = formData.get('delivery_type') || 'none';
        const billToOtherParty = formData.has('bill_to_other_party');
        const orderData = {
            ...directOrderCredit.confirmedOrder(),
            company_id: parseInt(formData.get('company_id')),
            order_date: formData.get('order_date'),
            party_id: parseInt(formData.get('party_id')),
            bill_to_other_party: billToOtherParty,
            billing_party_id: billToOtherParty && formData.get('billing_party_id')
                ? parseInt(formData.get('billing_party_id'))
                : null,
            priority: formData.get('priority'),
            has_scheduled_dispatch: deliveryType === 'scheduled',
            scheduled_dispatch_date: deliveryType === 'scheduled' ? (formData.get('scheduled_dispatch_date') || null) : null,
            is_recurring: deliveryType === 'recurring',
            trucks_per_delivery: deliveryType === 'recurring' && formData.get('trucks_per_delivery')
                ? parseInt(formData.get('trucks_per_delivery'))
                : null,
            delivery_frequency_days: deliveryType === 'recurring' && formData.get('delivery_frequency_days')
                ? parseInt(formData.get('delivery_frequency_days'))
                : null,
            total_deliveries: deliveryType === 'recurring' && formData.get('total_deliveries')
                ? parseInt(formData.get('total_deliveries'))
                : null,
            rep_reason: (formData.get('rep_reason') || '').trim(),
            deal_id: formData.get('deal_id') ? parseInt(formData.get('deal_id')) : null
        };
        
        this.inert = true;
        submitted = true;
        const response = await fetch('/api/credit/capture', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': formData.get('csrf_token')
            },
            body: JSON.stringify(orderData)
        });
        const result = await response.json();

        if (!response.ok || !result.success) {
            submitted = response.status >= 500;
            if (Number(result.evaluation?.tier) > 1) {
                this.inert = false;
                directOrderCredit.showRequiredReason();
                return;
            }
            throw new Error(result.error || 'Could not create this order.');
        }

        const orders = result.data?.orders;
        if (!Array.isArray(orders) || !orders.length || orders.some(o => !(Number(o.id) > 0))) {
            throw new Error('Order numbers were not returned.');
        }
        const receipt = document.getElementById('captureReceipt');
        document.getElementById('receiptTitle').textContent = orders.length === 1 ? 'Order created' : `${orders.length} orders created`;
        document.getElementById('receiptStatus').textContent = result.message || 'Open an order to see its status.';
        const links = document.getElementById('receiptLinks');
        links.replaceChildren();
        for (const order of orders) {
            const link = document.createElement('a');
            link.className = 'btn btn-primary';
            link.href = `/orders/${Number(order.id)}`;
            link.textContent = `View ${order.order_no || '#' + order.id}`;
            links.append(link);
        }
        confirmed = true;
        this.hidden = true;
        showSuccess('');
        receipt.hidden = false;
        receipt.focus();
    } catch (error) {
        this.inert = false;
        errorBox.textContent = submitted
            ? 'Could not confirm the save. Check All orders before trying again to avoid duplicates.'
            : error.message;
        errorBox.hidden = false;
        errorBox.focus();
    } finally {
        this.inert = false;
        submitBtn.disabled = confirmed;
        submitSpinner.classList.add('d-none');
    }
});

function syncDeliveryTypeUI() {
    const deliveryType = document.querySelector('input[name="delivery_type"]:checked')?.value || 'none';
    const scheduleOptions = document.getElementById('scheduleDispatchOptions');
    const recurringOptions = document.getElementById('recurringOptions');
    const dateInput = document.getElementById('scheduledDispatchDate');
    const trucksPerDelivery = document.getElementById('trucksPerDelivery');
    const deliveryFrequency = document.getElementById('deliveryFrequency');
    const totalDeliveries = document.getElementById('totalDeliveries');
    const orderDate = document.getElementById('orderDate').value;

    scheduleOptions.style.display = deliveryType === 'scheduled' ? 'block' : 'none';
    recurringOptions.style.display = deliveryType === 'recurring' ? 'block' : 'none';

    dateInput.required = deliveryType === 'scheduled';
    dateInput.disabled = !dateInput.required;
    trucksPerDelivery.required = deliveryType === 'recurring';
    deliveryFrequency.required = deliveryType === 'recurring';
    trucksPerDelivery.disabled = deliveryFrequency.disabled = deliveryType !== 'recurring';
    totalDeliveries.required = deliveryType === 'recurring';

    if (deliveryType === 'scheduled') {
        if (!dateInput.value && orderDate) {
            dateInput.value = orderDate;
        }
        dateInput.min = orderDate || '';
    } else {
        dateInput.value = '';
    }

    if (deliveryType !== 'recurring') {
        document.getElementById('deliveryPreview').style.display = 'none';
        totalDeliveries.value = '';
    }

    updateOrderSummary();
}

document.querySelectorAll('input[name="delivery_type"]').forEach(radio => {
    radio.addEventListener('change', syncDeliveryTypeUI);
});

document.getElementById('billToOtherParty').addEventListener('change', function() {
    const options = document.getElementById('billingPartyOptions');
    const card = document.getElementById('billingToggleCard');
    const billingSelect = document.getElementById('billingPartyId');

    if (this.checked) {
        options.style.display = 'block';
        card?.classList.add('active');
        billingSelect.required = true;
        const more = document.getElementById('moreOrderOptions');
        if (more) more.open = true;
    } else {
        options.style.display = 'none';
        card?.classList.remove('active');
        billingSelect.required = false;
        billingSelect.value = '';
        if (window.jQuery?.fn.select2) {
            $('#billingPartyId').trigger('change');
        }
    }
    updateOrderSummary();
});

document.getElementById('billingPartyId').addEventListener('change', updateOrderSummary);

document.getElementById('scheduledDispatchDate').addEventListener('change', updateOrderSummary);

document.getElementById('orderDate').addEventListener('change', function() {
    const sched = document.getElementById('scheduledDispatchDate');
    sched.min = this.value;
    if (sched.value && sched.value < this.value) {
        sched.value = this.value;
    }
    updateOrderSummary();
});

// Handle recurring delivery preview
function updateDeliveryPreview(plan) {
    const orderDate = document.getElementById('orderDate').value;
    const trucksPerDelivery = Number(document.getElementById('trucksPerDelivery').value);
    const deliveryFrequency = Number(document.getElementById('deliveryFrequency').value);
    const summary = document.getElementById('summaryRecurring');
    if (!orderDate || ![trucksPerDelivery, deliveryFrequency].every(v => Number.isSafeInteger(v) && v > 0) || !plan.every(Boolean)) {
        summary.textContent = '—';
        document.getElementById('deliveryPreview').style.display = 'none';
        document.getElementById('totalDeliveries').value = '';
        return;
    }
    
    const counts = plan.map(line => Math.ceil(line.trucks / trucksPerDelivery));
    document.getElementById('totalDeliveries').value = counts[0];
    summary.textContent = `${trucksPerDelivery} per grade every ${deliveryFrequency} day${deliveryFrequency === 1 ? '' : 's'}`;
    document.getElementById('schedulePreview').innerHTML = plan.map((line, index) => {
        const count = counts[index];
        const dates = [];
        const date = new Date(orderDate + 'T00:00:00Z');
        for (let n = 0; n < Math.min(count, 5); n++) {
            if (!Number.isFinite(date.getTime())) break;
            const load = Math.min(trucksPerDelivery, line.trucks - n * trucksPerDelivery);
            dates.push(`${formatDate(date.toISOString().slice(0, 10))}: ${load} truck${load === 1 ? '' : 's'}`);
            date.setUTCDate(date.getUTCDate() + deliveryFrequency);
        }
        if (count > dates.length) dates.push(`+${count - dates.length} more`);
        return `<div><strong>Grade ${index + 1} · ${count} ${count === 1 ? 'delivery' : 'deliveries'}</strong><br>${dates.join(' · ')}</div>`;
    }).join('');
    document.getElementById('deliveryPreview').style.display = 'block';
}

// Add event listeners for preview updates
['trucksPerDelivery', 'deliveryFrequency', 'orderDate'].forEach(id => {
    document.getElementById(id).addEventListener('input', updateOrderSummary);
});

document.getElementById('orderDate').addEventListener('change', updateOrderSummary);
document.getElementById('priority').addEventListener('change', updateOrderSummary);

document.querySelectorAll('input[name="order_qty_mode"]').forEach(radio => {
    radio.addEventListener('change', toggleQtyMode);
});

function toggleQtyMode() {
    const mode = document.querySelector('input[name="order_qty_mode"]:checked')?.value || 'trucks';
    const trucksGroup = document.getElementById('trucksQtyGroup');
    const weightGroup = document.getElementById('weightQtyGroup');
    const orderQty = document.getElementById('orderQty');
    const orderWeight = document.getElementById('orderWeight');

    trucksGroup.style.display = mode === 'weight' ? 'none' : 'block';
    weightGroup.style.display = mode === 'weight' ? 'block' : 'none';
    orderQty.disabled = orderWeight.required = mode === 'weight';
    orderWeight.disabled = orderQty.required = mode !== 'weight';
    updateOrderSummary();
}

// Load form data on page load
document.addEventListener('DOMContentLoaded', function() {
    toggleQtyMode();
    syncDeliveryTypeUI();
    directOrderCredit = initDirectOrderCredit();
    if (window.jQuery) $('#billingPartyId').on('change', updateOrderSummary);
    loadFormData();
    updateOrderSummary();
});
</script>
