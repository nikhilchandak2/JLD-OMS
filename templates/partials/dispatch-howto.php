<?php
$howtoRole = $user['role'] ?? '';
$howtoQueue = in_array($howtoRole, ['admin', 'dispatch', 'order_processing'], true);
$howtoLists = in_array($howtoRole, ['admin', 'dispatch', 'order_processing', 'entry'], true);
?>
<div class="card mb-3">
    <div class="card-body py-3">
        <div class="fw-semibold mb-2">How to use Dispatch</div>
        <ol class="mb-0 ps-3">
            <?php if ($howtoQueue): ?>
            <li><strong>Queue</strong> — see waiting orders. Dispatch records only after the Busy invoice is uploaded.</li>
            <?php endif; ?>
            <?php if ($howtoLists): ?>
            <li><strong>History</strong> — look up trucks already sent. Rejected trucks are on the same History page.</li>
            <?php endif; ?>
            <?php if ($howtoLists): ?>
            <li><strong>Busy invoices</strong> — upload the Busy file. Invoices map to the earliest matching order first. If one stays unmapped, click Map and choose the order.</li>
            <?php endif; ?>
        </ol>
        <?php if ($howtoQueue): ?>
        <p class="small text-muted mb-0 mt-2">Work overdue and urgent orders first. An order waiting for Director approval stays off the queue until it is cleared.</p>
        <?php endif; ?>
    </div>
</div>
