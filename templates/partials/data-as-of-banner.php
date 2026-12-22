<?php
/**
 * Shared DataAsOfBanner placeholder. JS hydrates it from /api/data-feeds/as-of.
 *
 * Amber = past the configured deadline. Red = more than one business day old
 * or a missing entity feed. Never implies live ledger/dispatch data.
 *
 * @var string $feedKey ledger|dispatch_day_file
 * @var string $mode group|company
 * @var int|null $companyId
 */
$feedPolicy = new \App\Services\DataFeedPolicy();
$feedRole = $user['role'] ?? null;
$feedKey = $feedKey ?? 'ledger';
$mode = $mode ?? 'group';
$companyId = $companyId ?? null;
$feedLabel = $feedKey === 'ledger' ? 'Ledger' : 'Dispatch';
if (!$feedPolicy->can($feedRole, \App\Services\DataFeedPolicy::VIEW)): ?>
<span class="feed-unverified"><?= $feedLabel ?>: update time unavailable · Not live</span>
<?php return; endif;
?>
<details class="data-as-of-banner"
     data-feed-key="<?= htmlspecialchars($feedKey, ENT_QUOTES, 'UTF-8') ?>"
     data-mode="<?= htmlspecialchars($mode, ENT_QUOTES, 'UTF-8') ?>"
     <?php if ($mode === 'company' && $companyId): ?>data-company-id="<?= (int)$companyId ?>"<?php endif; ?>>
    <summary><span role="status"><?= $feedLabel ?>: checking update time…</span></summary>
    <div class="feed-message">Figures are not live.</div>
    <?php if ($feedPolicy->can($feedRole, \App\Services\DataFeedPolicy::UPLOAD)): ?>
        <a class="fw-semibold" href="/data-feeds/upload?feed_key=<?= rawurlencode($feedKey) ?>">Upload <?= strtolower($feedLabel) ?> file</a>
    <?php endif; ?>
</details>
