<?php
$reminderCompany = (string)($reminder_default_company ?? '');
$activeCompanyName = (string)($active_company['name'] ?? '');
$reports = is_array($reminder_reports ?? null) ? $reminder_reports : [];

$formatWhen = static function (string $value): string {
    if ($value === '') {
        return '—';
    }
    try {
        $dt = new DateTimeImmutable($value);
        return $dt->setTimezone(new DateTimeZone('Asia/Kolkata'))->format('d M Y, h:i A') . ' IST';
    } catch (Exception $e) {
        return $value;
    }
};
?>
<?php include __DIR__ . '/../partials/accounts-nav.php'; ?>
<div class="page-header">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
        <div>
            <h1 class="page-title"><i class="bi bi-file-earmark-pdf me-2"></i>Reminder delivery reports</h1>
            <p class="page-subtitle mb-0">Past reminder runs for the company selected in the header, newest first. Open a report in the browser or download the PDF.</p>
        </div>
        <a href="/admin/reminders" class="btn btn-outline-secondary">Back to reminders</a>
    </div>
</div>

<?php if ($reminderCompany === ''): ?>
<div class="alert alert-warning">
    Delivery reports use the header company switcher. Switch to JLD Minerals or Jaichand Lal Daga in the header<?= $activeCompanyName !== '' ? '. Reminders are not set up for ' . htmlspecialchars($activeCompanyName) : '' ?>.
</div>
<?php else: ?>
<p class="mb-3">Showing delivery reports for <strong><?= htmlspecialchars($activeCompanyName !== '' ? $activeCompanyName : 'the company selected in the header') ?></strong></p>

<div class="card">
    <div class="card-header"><i class="bi bi-clock-history me-2"></i>Reports</div>
    <div class="card-body p-0">
        <?php if ($reports === []): ?>
        <p class="text-muted mb-0 p-3">No reminder runs are stored for this company yet.</p>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead>
                    <tr>
                        <th>When</th>
                        <th>Status</th>
                        <th>CSV</th>
                        <th>Report</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($reports as $report): ?>
                    <?php
                    $status = (string)($report['status'] ?? '');
                    $badge = match ($status) {
                        'completed' => 'bg-success',
                        'failed' => 'bg-danger',
                        'running', 'pending' => 'bg-primary',
                        default => 'bg-secondary',
                    };
                    $when = (string)(($report['completed_at'] ?? '') !== '' ? $report['completed_at'] : ($report['started_at'] ?? $report['created_at'] ?? ''));
                    ?>
                    <tr>
                        <td><?= htmlspecialchars($formatWhen($when)) ?></td>
                        <td><span class="badge <?= $badge ?>"><?= htmlspecialchars($status !== '' ? $status : 'unknown') ?></span></td>
                        <td><?= htmlspecialchars((string)($report['csv_name'] ?? '') !== '' ? (string)$report['csv_name'] : '—') ?></td>
                        <td>
                            <?php if (!empty($report['report_available'])): ?>
                            <a class="btn btn-sm btn-outline-primary" href="<?= htmlspecialchars((string)$report['open_url']) ?>" target="_blank" rel="noopener">Open</a>
                            <a class="btn btn-sm btn-outline-success" href="<?= htmlspecialchars((string)$report['download_url']) ?>">Download</a>
                            <?php else: ?>
                            <span class="text-muted">Report not available</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
