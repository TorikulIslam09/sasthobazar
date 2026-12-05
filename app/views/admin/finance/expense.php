<?php
/** One expense. Vars: $e, $ledger, $audit */
$tone = ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger', 'reversed' => 'secondary'];
$rows = [
    'fin_exp_title'      => e($e['title'] ?? '—'),
    'category'           => e(tr($e['name_bn'], $e['name_en'])) . ((int) $e['in_pnl'] ? '' : ' <span class="badge text-bg-light">' . e(__('fin_not_in_pl')) . '</span>'),
    'amount'             => '<strong>' . e(money($e['amount'])) . '</strong>',
    'fin_exp_date'       => e(dt($e['entry_date'], 'd M Y')),
    'fin_payment_method' => e(__('acc_pm_' . $e['payment_method'])),
    'fin_paid_from'      => $e['account_id'] ? '<a href="' . e(url('admin/finance/accounts/' . (int) $e['account_id'])) . '">' . e($e['account_name']) . '</a>' : '—',
    'fin_paid_to'        => e($e['paid_to'] ?? '—'),
    'fin_txn_ref'        => e($e['reference'] ?? '—'),
    'fin_txn_no'         => e($e['txn_no'] ?? '—'),
    'description'        => nl2br(e($e['description'] ?? '—')),
    'notes'              => nl2br(e($e['notes'] ?? '—')),
    'fin_added_by'       => e(($e['created_name'] ?? '') . ' · ' . dt($e['created_at'], 'd M Y, h:i A')),
];
if ($e['approved_by']) {
    $rows[$e['status'] === 'rejected' ? 'fin_rejected_by' : 'fin_approved_by'] = e(($e['approved_name'] ?? '') . ' · ' . dt((string) $e['approved_at'], 'd M Y, h:i A'))
        . ($e['reject_reason'] ? '<div class="text-danger">' . e($e['reject_reason']) . '</div>' : '');
}
if ($e['status'] === 'reversed') {
    $rows['fin_reversed_by'] = e(($e['reversed_name'] ?? '') . ' · ' . dt((string) $e['reversed_at'], 'd M Y, h:i A')) . '<div class="text-danger">' . e($e['reverse_reason'] ?? '') . '</div>';
}
$canApprove = can('expenses.approve');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0"><i class="bi bi-wallet2"></i> <?= e($e['entry_no']) ?> <span class="badge text-bg-<?= $tone[$e['status']] ?>"><?= e(__('fexp_' . $e['status'])) ?></span></h1>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($e['status'] === 'pending' && $canApprove): ?>
            <form method="post" action="<?= e(url('admin/finance/expenses/' . (int) $e['id'] . '/approve')) ?>" data-confirm="<?= e(__('fin_approve_confirm', ['amount' => money($e['amount'])])) ?>">
                <?= csrf_field() ?><button class="btn btn-success btn-sm"><i class="bi bi-check2-circle"></i> <?= e(__('fin_approve')) ?></button>
            </form>
            <form method="post" action="<?= e(url('admin/finance/expenses/' . (int) $e['id'] . '/reject')) ?>">
                <?= csrf_field() ?><input type="hidden" name="reason" value="">
                <button class="btn btn-outline-danger btn-sm" data-reason-prompt="<?= e(__('fin_reject_prompt')) ?>"><i class="bi bi-x-circle"></i> <?= e(__('fin_reject')) ?></button>
            </form>
        <?php endif; ?>
        <?php if (in_array($e['status'], ['pending', 'rejected'], true) && can('expenses.edit') || ($e['status'] === 'approved' && can('expenses.edit') && $canApprove)): ?>
            <a class="btn btn-outline-primary btn-sm" href="<?= e(url('admin/finance/expenses/' . (int) $e['id'] . '/edit')) ?>"><i class="bi bi-pencil"></i> <?= e(__('edit')) ?></a>
        <?php endif; ?>
        <?php if ($e['status'] === 'approved' && $canApprove): ?>
            <form method="post" action="<?= e(url('admin/finance/expenses/' . (int) $e['id'] . '/reverse')) ?>">
                <?= csrf_field() ?><input type="hidden" name="reason" value="">
                <button class="btn btn-outline-danger btn-sm" data-reason-prompt="<?= e(__('fin_reverse_prompt')) ?>"><i class="bi bi-arrow-counterclockwise"></i> <?= e(__('fin_reverse')) ?></button>
            </form>
        <?php endif; ?>
        <?php if (in_array($e['status'], ['pending', 'rejected'], true) && can('expenses.delete')): ?>
            <form method="post" action="<?= e(url('admin/finance/expenses/' . (int) $e['id'] . '/delete')) ?>" data-confirm="<?= e(__('fin_delete_expense_confirm')) ?>" data-confirm-danger="1">
                <?= csrf_field() ?><button class="btn btn-outline-danger btn-sm"><i class="bi bi-trash"></i> <?= e(__('delete')) ?></button>
            </form>
        <?php endif; ?>
        <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('admin/finance/expenses')) ?>"><i class="bi bi-arrow-left"></i> <?= e(__('back')) ?></a>
    </div>
</div>
<?= View::partial('admin/finance/_nav', ['active' => 'expenses']) ?>
<div class="row g-3">
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-semibold small"><?= e(__('details')) ?></div>
            <table class="table table-sm mb-0 small">
                <?php foreach ($rows as $k => $v): ?><tr><th class="text-muted fw-normal" style="width: 34%"><?= e(__($k)) ?></th><td><?= $v ?></td></tr><?php endforeach; ?>
                <tr><th class="text-muted fw-normal"><?= e(__('fin_receipt_invoice')) ?></th><td><?= $e['receipt_path'] ? '<a href="' . e(url('admin/finance/expenses/' . (int) $e['id'] . '/receipt')) . '" target="_blank" rel="noopener"><i class="bi bi-paperclip"></i> ' . e($e['receipt_name'] ?: __('fin_receipt')) . '</a>' : '—' ?></td></tr>
            </table>
        </div>
    </div>
    <div class="col-lg-5">
        <?= View::partial('admin/finance/_history', ['ledger' => $ledger, 'audit' => $audit]) ?>
    </div>
</div>
