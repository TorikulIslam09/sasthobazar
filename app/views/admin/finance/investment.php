<?php
/** One investment / withdrawal. Vars: $iv, $ledger, $audit */
$rows = [
    'fin_investor'       => '<a href="' . e(url('admin/finance/investors/' . (int) $iv['investor_id'])) . '">' . e($iv['investor_name']) . '</a> · ' . e($iv['investor_phone']),
    'type'               => e(__('fin_kind_' . $iv['kind'])),
    'amount'             => '<strong>' . e(money($iv['amount'])) . '</strong>',
    'date'               => e(dt($iv['invest_date'], 'd M Y')),
    'fin_payment_method' => e(__('acc_pm_' . $iv['payment_method'])),
    $iv['kind'] === 'withdrawal' ? 'fin_paid_from' : 'fin_received_into' => '<a href="' . e(url('admin/finance/accounts/' . (int) $iv['account_id'])) . '">' . e($iv['account_name']) . '</a>',
    'fin_txn_ref'        => e($iv['reference'] ?? '—'),
    'fin_txn_no'         => e($iv['txn_no'] ?? '—'),
    'fin_purpose'        => e($iv['purpose'] ?? '—'),
    'notes'              => nl2br(e($iv['notes'] ?? '—')),
    'fin_created_by'     => e(($iv['created_name'] ?? '') . ' · ' . dt($iv['created_at'], 'd M Y, h:i A')),
];
if ($iv['updated_name']) {
    $rows['fin_updated_by'] = e($iv['updated_name'] . ' · ' . dt((string) $iv['updated_at'], 'd M Y, h:i A'));
}
if ($iv['status'] === 'reversed') {
    $rows['fin_reversed_by'] = e(($iv['reversed_name'] ?? '') . ' · ' . dt((string) $iv['reversed_at'], 'd M Y, h:i A')) . '<div class="text-danger">' . e($iv['reverse_reason'] ?? '') . '</div>';
}
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0"><i class="bi bi-piggy-bank"></i> <?= e($iv['investment_no']) ?>
        <span class="badge text-bg-<?= $iv['status'] === 'confirmed' ? 'success' : 'secondary' ?>"><?= e(__('fin_is_' . $iv['status'])) ?></span></h1>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($iv['status'] === 'confirmed' && can('investments.edit')): ?>
            <a class="btn btn-outline-primary btn-sm" href="<?= e(url('admin/finance/investments/' . (int) $iv['id'] . '/edit')) ?>"><i class="bi bi-pencil"></i> <?= e(__('edit')) ?></a>
            <form method="post" action="<?= e(url('admin/finance/investments/' . (int) $iv['id'] . '/reverse')) ?>">
                <?= csrf_field() ?><input type="hidden" name="reason" value="">
                <button class="btn btn-outline-danger btn-sm" data-reason-prompt="<?= e(__('fin_reverse_prompt')) ?>"><i class="bi bi-arrow-counterclockwise"></i> <?= e(__('fin_reverse')) ?></button>
            </form>
        <?php endif; ?>
        <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('admin/finance/investments')) ?>"><i class="bi bi-arrow-left"></i> <?= e(__('back')) ?></a>
    </div>
</div>
<?= View::partial('admin/finance/_nav', ['active' => 'investments']) ?>
<div class="row g-3">
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-semibold small"><?= e(__('details')) ?></div>
            <table class="table table-sm mb-0 small">
                <?php foreach ($rows as $k => $v): ?><tr><th class="text-muted fw-normal" style="width: 34%"><?= e(__($k)) ?></th><td><?= $v ?></td></tr><?php endforeach; ?>
                <tr><th class="text-muted fw-normal"><?= e(__('fin_receipt')) ?></th><td><?= $iv['receipt_path'] ? '<a href="' . e(url('admin/finance/investments/' . (int) $iv['id'] . '/receipt')) . '" target="_blank" rel="noopener"><i class="bi bi-paperclip"></i> ' . e($iv['receipt_name'] ?: __('fin_receipt')) . '</a>' : '—' ?></td></tr>
            </table>
        </div>
    </div>
    <div class="col-lg-5">
        <?= View::partial('admin/finance/_history', ['ledger' => $ledger, 'audit' => $audit]) ?>
    </div>
</div>
