<?php
/** Ledger rows. Vars: $rows (fin_transactions + from_name, to_name, by_name, approved_name?, reversal_no?, original_no?), $actions (bool) */
$tone = ['investment' => 'primary', 'withdrawal' => 'warning', 'expense' => 'danger', 'cod_deposit' => 'success', 'transfer' => 'secondary',
         'receipt' => 'success', 'payment' => 'danger', 'reversal' => 'dark'];
$canReverse = $actions && can('fin_accounts.edit');
?>
<div class="table-responsive">
    <table class="table table-sm table-hover align-middle mb-0 small">
        <thead class="table-light"><tr>
            <th><?= e(__('date')) ?></th><th><?= e(__('fin_txn_no')) ?></th><th><?= e(__('type')) ?></th><th><?= e(__('fin_from_to')) ?></th>
            <th><?= e(__('rp_method')) ?></th><th><?= e(__('fin_txn_ref')) ?></th><th><?= e(__('notes')) ?></th><th class="text-end"><?= e(__('amount')) ?></th>
            <th><?= e(__('fin_created_by')) ?></th><?php if ($canReverse): ?><th></th><?php endif; ?>
        </tr></thead>
        <tbody>
        <?php if (!$rows): ?><tr><td colspan="10" class="text-center text-muted py-4"><?= e(__('no_records')) ?></td></tr><?php endif; ?>
        <?php foreach ($rows as $t): $in = !$t['from_account_id']; $out = !$t['to_account_id']; ?>
            <tr class="<?= $t['status'] === 'reversed' ? 'text-decoration-line-through text-muted' : '' ?>">
                <td class="text-nowrap"><?= e(dt($t['txn_date'], 'd M Y')) ?></td>
                <td class="text-nowrap font-monospace"><?= e($t['txn_no']) ?></td>
                <td>
                    <span class="badge text-bg-<?= $tone[$t['type']] ?? 'secondary' ?>"><?= e(__('fin_tt_' . $t['type'])) ?></span>
                    <?php if ($t['purpose'] && $t['type'] !== 'reversal'): ?><div class="text-muted"><?= e(__('fin_pp_' . $t['purpose'])) ?></div><?php endif; ?>
                    <?php if ($t['status'] === 'reversed'): ?><div class="text-danger" style="text-decoration:none"><?= e(__('fin_ts_reversed')) ?><?= !empty($t['reversal_no']) ? ' · ' . e($t['reversal_no']) : '' ?></div><?php endif; ?>
                    <?php if (!empty($t['original_no'])): ?><div class="text-muted"><?= e(__('fin_reverses', ['no' => $t['original_no']])) ?></div><?php endif; ?>
                </td>
                <td class="text-nowrap"><?= e($t['from_name'] ?? '—') ?> <i class="bi bi-arrow-right"></i> <?= e($t['to_name'] ?? '—') ?></td>
                <td><?= e(__('acc_pm_' . $t['method'])) ?></td>
                <td class="text-break"><?= e($t['reference'] ?? '') ?></td>
                <td class="text-break" style="max-width: 260px"><?= e($t['notes'] ?? '') ?></td>
                <td class="text-end text-nowrap fw-semibold <?= $in ? 'text-success' : ($out ? 'text-danger' : '') ?>"><?= $in ? '+' : ($out ? '−' : '⇄ ') ?><?= e(money($t['amount'])) ?></td>
                <td class="text-nowrap"><?= e($t['by_name'] ?? '') ?></td>
                <?php if ($canReverse): ?>
                    <td class="text-end">
                        <?php if ($t['source_type'] === 'manual' && $t['status'] === 'posted' && $t['type'] !== 'reversal'): ?>
                            <form method="post" action="<?= e(url('admin/finance/transactions/' . (int) $t['id'] . '/reverse')) ?>" class="d-inline" data-reason-form>
                                <?= csrf_field() ?><input type="hidden" name="back" value="ledger"><input type="hidden" name="reason" value="">
                                <button class="btn btn-outline-danger btn-sm py-0" data-reason-prompt="<?= e(__('fin_reverse_prompt')) ?>" title="<?= e(__('fin_reverse')) ?>"><i class="bi bi-arrow-counterclockwise"></i></button>
                            </form>
                        <?php endif; ?>
                    </td>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
