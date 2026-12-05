<?php
/** Account statement. Vars: $a (account + balance), $f, $rows (+ in, out, running), $opening, $closing */
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h4 mb-0"><i class="bi bi-safe"></i> <?= e($a['name']) ?> <span class="badge text-bg-light"><?= e(__('fin_acct_' . $a['type'])) ?></span></h1>
        <div class="small text-muted"><?= e(trim(($a['bank_name'] ?? '') . ' ' . ($a['account_no'] ?? ''))) ?> · <?= e(__('fin_balance')) ?>: <strong><?= e(money($a['balance'])) ?></strong></div>
    </div>
    <div class="d-flex gap-2 d-print-none">
        <?php if (can('fin_reports.view')): ?><a class="btn btn-outline-secondary btn-sm" href="<?= e(url('admin/finance/reports/cashflow?account=' . (int) $a['id'] . '&from=' . $f['from'] . '&to=' . $f['to'])) ?>"><i class="bi bi-download"></i> <?= e(__('export')) ?></a><?php endif; ?>
        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print()"><i class="bi bi-printer"></i> <?= e(__('print')) ?></button>
        <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('admin/finance/accounts')) ?>"><i class="bi bi-arrow-left"></i> <?= e(__('back')) ?></a>
    </div>
</div>
<?= View::partial('admin/finance/_nav', ['active' => 'accounts']) ?>
<?= View::partial('admin/finance/_range', ['f' => $f, 'base' => 'admin/finance/accounts/' . (int) $a['id']]) ?>

<div class="row g-3 mb-3">
    <?php foreach ([['fin_opening', $opening], ['fin_money_in', array_sum(array_column($rows, 'in'))], ['fin_money_out', array_sum(array_column($rows, 'out'))], ['fin_closing', $closing]] as [$l, $v]): ?>
        <div class="col-6 col-md-3"><div class="card stat-card border-0 shadow-sm h-100"><div class="card-body"><div class="small text-muted"><?= e(__($l)) ?></div><div class="fs-5 fw-semibold <?= $v < 0 ? 'text-danger' : '' ?>"><?= e(money($v)) ?></div></div></div></div>
    <?php endforeach; ?>
</div>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0 small">
            <thead class="table-light"><tr><th><?= e(__('date')) ?></th><th><?= e(__('fin_txn_no')) ?></th><th><?= e(__('type')) ?></th><th><?= e(__('fin_counter_account')) ?></th><th><?= e(__('fin_txn_ref')) ?></th><th><?= e(__('notes')) ?></th><th class="text-end"><?= e(__('fin_money_in')) ?></th><th class="text-end"><?= e(__('fin_money_out')) ?></th><th class="text-end"><?= e(__('fin_balance')) ?></th></tr></thead>
            <tbody>
                <tr class="table-light"><td colspan="8" class="fw-semibold"><?= e(__('fin_opening')) ?> (<?= e(dt($f['from'], 'd M Y')) ?>)</td><td class="text-end fw-semibold"><?= e(money($opening)) ?></td></tr>
                <?php foreach ($rows as $t): ?>
                    <tr class="<?= $t['status'] === 'reversed' ? 'text-muted' : '' ?>">
                        <td class="text-nowrap"><?= e(dt($t['txn_date'], 'd M Y')) ?></td>
                        <td class="font-monospace text-nowrap"><?= e($t['txn_no']) ?></td>
                        <td><?= e(__('fin_tt_' . $t['type'])) ?><?= $t['status'] === 'reversed' ? ' <span class="badge text-bg-secondary">' . e(__('fin_ts_reversed')) . '</span>' : '' ?></td>
                        <td><?= e((int) $t['to_account_id'] === (int) $a['id'] ? ($t['from_name'] ?? '—') : ($t['to_name'] ?? '—')) ?></td>
                        <td class="text-break"><?= e($t['reference'] ?? '') ?></td>
                        <td class="text-break" style="max-width:260px"><?= e($t['notes'] ?? '') ?></td>
                        <td class="text-end text-success text-nowrap"><?= $t['in'] ? e(money($t['in'])) : '' ?></td>
                        <td class="text-end text-danger text-nowrap"><?= $t['out'] ? e(money($t['out'])) : '' ?></td>
                        <td class="text-end text-nowrap fw-semibold <?= $t['running'] < 0 ? 'text-danger' : '' ?>"><?= e(money($t['running'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$rows): ?><tr><td colspan="9" class="text-center text-muted py-4"><?= e(__('no_records')) ?></td></tr><?php endif; ?>
            </tbody>
            <tfoot class="table-light fw-semibold"><tr><td colspan="8"><?= e(__('fin_closing')) ?> (<?= e(dt($f['to'], 'd M Y')) ?>)</td><td class="text-end"><?= e(money($closing)) ?></td></tr></tfoot>
        </table>
    </div>
</div>
