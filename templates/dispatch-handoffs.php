<?php include __DIR__ . '/partials/dispatch-nav.php'; ?>

<div class="page-header mb-3">
    <h1 class="page-title"><i class="bi bi-receipt me-2" aria-hidden="true"></i>Invoice review</h1>
    <p class="page-subtitle mb-0">
        Busy invoices that need Accounts to check the company or the order link. This list is read-only.
    </p>
</div>

<?php if (!empty($can_ack_accounts) && !empty($invoice_review['total'])): ?>
<details class="alert alert-warning" id="invoice-review" <?= $review_page > 1 ? 'open' : '' ?>>
    <summary class="fw-semibold">Busy invoices awaiting Accounts review (<?= (int)$invoice_review['total'] ?>)</summary>
    <p class="small my-2 text-break">
        <?php if (!empty($active_company['name'])): ?>
        <strong><?= htmlspecialchars($active_company['name'], ENT_QUOTES, 'UTF-8') ?></strong> ·
        <?php endif; ?>
        Check the original invoice and company with Dispatch before remapping. This list is read-only.
    </p>
    <div class="table-responsive">
        <table class="table table-sm mb-2">
            <thead><tr><th>Invoice</th><th>Date</th><th>Party</th><th>Product</th><th>Reason</th></tr></thead>
            <tbody>
            <?php foreach ($invoice_review['rows'] as $invoice): ?>
                <tr>
                    <?php foreach (['invoice_no', 'invoice_date', 'party_name', 'product_name', 'error_message'] as $field): ?>
                        <td><?= htmlspecialchars((string)($invoice[$field] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($review_page > 1): ?>
        <a href="?review_page=<?= $review_page - 1 ?>#invoice-review" class="me-3">Previous invoices</a>
    <?php endif; ?>
    <?php if ($review_page * $review_limit < $invoice_review['total']): ?>
        <a href="?review_page=<?= $review_page + 1 ?>#invoice-review">Next invoices</a>
    <?php endif; ?>
</details>
<?php elseif (!empty($can_ack_accounts)): ?>
<p class="alert alert-secondary" id="invoice-review">
    <?= isset($invoice_review['total']) ? 'No invoices need review for this company.' : 'Invoice review is unavailable. Check the active company.' ?>
</p>
<?php endif; ?>
<?php if (!empty($can_ack_accounts)): ?>
<script>
if (window.location.hash === '#invoice-review') {
    const review = document.getElementById('invoice-review');
    review.hidden = false;
    if (review.tagName === 'DETAILS') review.open = true;
}
</script>
<?php endif; ?>
