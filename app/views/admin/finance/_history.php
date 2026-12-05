<?php
/** Ledger rows + audit trail of a finance record. Vars: $ledger, $audit */
?>
<div class="card border-0 shadow-sm mb-3">
    <div class="card-header bg-white fw-semibold small"><i class="bi bi-list-columns-reverse"></i> <?= e(__('fin_ledger_entries')) ?></div>
    <ul class="list-group list-group-flush small">
        <?php if (!$ledger): ?><li class="list-group-item text-muted"><?= e(__('fin_no_ledger_yet')) ?></li><?php endif; ?>
        <?php foreach ($ledger as $t): ?>
            <li class="list-group-item <?= $t['status'] === 'reversed' ? 'text-muted' : '' ?>">
                <div class="d-flex justify-content-between">
                    <span class="font-monospace"><?= e($t['txn_no']) ?></span>
                    <strong class="<?= $t['to_account_id'] ? 'text-success' : 'text-danger' ?>"><?= $t['to_account_id'] ? '+' : '−' ?><?= e(money($t['amount'])) ?></strong>
                </div>
                <div><?= e(__('fin_tt_' . $t['type'])) ?> · <?= e($t['from_name'] ?? '—') ?> → <?= e($t['to_name'] ?? '—') ?> · <?= e(dt($t['txn_date'], 'd M Y')) ?></div>
                <?php if ($t['status'] === 'reversed'): ?><span class="badge text-bg-secondary"><?= e(__('fin_ts_reversed')) ?></span><?php endif; ?>
                <?php if ($t['type'] === 'reversal'): ?><div class="text-muted"><?= e($t['notes'] ?? '') ?></div><?php endif; ?>
                <div class="text-muted"><?= e($t['by_name'] ?? '') ?> · <?= e(dt($t['created_at'], 'd M Y, h:i A')) ?></div>
            </li>
        <?php endforeach; ?>
    </ul>
</div>
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white fw-semibold small"><i class="bi bi-clock-history"></i> <?= e(__('fin_audit_trail')) ?></div>
    <ul class="list-group list-group-flush small">
        <?php if (!$audit): ?><li class="list-group-item text-muted"><?= e(__('no_records')) ?></li><?php endif; ?>
        <?php foreach ($audit as $a): ?>
            <li class="list-group-item">
                <div class="d-flex justify-content-between"><?php $ak = 'fin_aud_' . str_replace(['finance.', '.'], ['', '_'], $a['action']); $al = __($ak); ?><span class="fw-semibold"><?= e($al === $ak ? $a['action'] : $al) ?></span><span class="text-muted"><?= e(dt($a['created_at'], 'd M Y, h:i A')) ?></span></div>
                <div class="text-muted"><?= e($a['user_name'] ?? '—') ?></div>
            </li>
        <?php endforeach; ?>
    </ul>
</div>
