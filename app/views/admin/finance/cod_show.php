<?php
/** One COD collection with its money trail. Vars: $c, $events, $problems */
$tone = ['pending' => 'secondary', 'collected' => 'warning', 'submitted' => 'info', 'deposited' => 'primary', 'reconciled' => 'success', 'cancelled' => 'light'];
$steps = ['pending', 'collected', 'submitted', 'deposited', 'reconciled'];
$at = array_search($c['status'], $steps, true);
$rows = [
    'order'               => '<a href="' . e(url('admin/orders/' . (int) $c['order_id'])) . '">' . e($c['order_no']) . '</a> · ' . e(__('ps_' . $c['payment_status'])),
    'customer'            => e($c['customer_name']) . ' · ' . e($c['customer_phone']),
    'courier'             => e($c['courier_name'] ?? __('own_delivery')) . ($c['tracking_no'] ? ' · ' . e($c['tracking_no']) : ''),
    'fin_delivery_person' => e($c['delivery_person'] ?? '—'),
    'fin_holder'          => e($c['holder_name'] ?? '—'),
    'fin_cod_amount'      => e(money($c['cod_amount'])),
    'fin_cod_collected'   => e(money($c['collected_amount'])) . ($c['collected_at'] ? ' · ' . e(dt($c['collected_at'], 'd M Y, h:i A')) : ''),
    'rp_courier_fees'     => e(money($c['courier_fee'])),
    'fin_handover'        => e(money($c['handover_amount'])),
    'fin_received_by'     => e($c['received_name'] ?? '—') . ($c['submitted_at'] ? ' · ' . e(dt($c['submitted_at'], 'd M Y')) : ''),
    'rp_method'           => $c['payment_method'] ? e(__('acc_pm_' . $c['payment_method'])) : '—',
    'fin_txn_ref'         => e($c['reference'] ?? '—'),
    'fin_deposit_into'    => $c['account_name'] ? e($c['account_name']) . ' · ' . e($c['deposit_txn_no'] ?? '') . ($c['deposited_at'] ? ' · ' . e(dt($c['deposited_at'], 'd M Y')) : '') : '—',
    'fin_reconciled_by'   => $c['reconciled_at'] ? e(($c['reconciled_name'] ?? '') . ' · ' . dt($c['reconciled_at'], 'd M Y, h:i A')) : '—',
];
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0"><i class="bi bi-cash-stack"></i> <?= e(__('fin_cod_title')) ?> · <?= e($c['order_no']) ?> <span class="badge text-bg-<?= $tone[$c['status']] ?>"><?= e(__('fcod_' . $c['status'])) ?></span></h1>
    <div class="d-flex gap-2">
        <?php if (can('cod_collections.edit') && $c['status'] === 'deposited'): ?>
            <form method="post" action="<?= e(url('admin/finance/cod/' . (int) $c['id'] . '/undo-deposit')) ?>">
                <?= csrf_field() ?><input type="hidden" name="reason" value="">
                <button class="btn btn-outline-danger btn-sm" data-reason-prompt="<?= e(__('fin_undo_deposit_prompt')) ?>"><i class="bi bi-arrow-counterclockwise"></i> <?= e(__('fin_undo_deposit')) ?></button>
            </form>
        <?php endif; ?>
        <?php if (can('cod_collections.edit') && $c['status'] === 'reconciled'): ?>
            <form method="post" action="<?= e(url('admin/finance/cod/' . (int) $c['id'] . '/unreconcile')) ?>" data-confirm="<?= e(__('fin_unreconcile_confirm')) ?>">
                <?= csrf_field() ?><button class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-counterclockwise"></i> <?= e(__('fin_unreconcile')) ?></button>
            </form>
        <?php endif; ?>
        <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('admin/finance/cod')) ?>"><i class="bi bi-arrow-left"></i> <?= e(__('back')) ?></a>
    </div>
</div>
<?= View::partial('admin/finance/_nav', ['active' => 'cod']) ?>

<?php if ($c['status'] !== 'cancelled'): ?>
    <div class="d-flex flex-wrap gap-1 mb-3">
        <?php foreach ($steps as $i => $s): ?>
            <span class="badge rounded-pill <?= $at !== false && $i <= $at ? 'text-bg-' . $tone[$s] : 'text-bg-light border' ?>"><?= $i + 1 ?>. <?= e(__('fcod_' . $s)) ?></span>
            <?php if ($i < 4): ?><i class="bi bi-chevron-right text-muted small"></i><?php endif; ?>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php if ($problems): ?>
    <div class="alert alert-warning small"><strong><?= e(__('fin_cod_not_reconciled')) ?></strong><ul class="mb-0"><?php foreach ($problems as $p): ?><li><?= e($p) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm">
            <table class="table table-sm mb-0 small">
                <?php foreach ($rows as $k => $v): ?><tr><th class="text-muted fw-normal" style="width: 34%"><?= e(__($k)) ?></th><td><?= $v ?></td></tr><?php endforeach; ?>
            </table>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-semibold small"><i class="bi bi-clock-history"></i> <?= e(__('fin_timeline')) ?></div>
            <ul class="list-group list-group-flush small">
                <?php if (!$events): ?><li class="list-group-item text-muted"><?= e(__('no_records')) ?></li><?php endif; ?>
                <?php foreach ($events as $ev): ?>
                    <li class="list-group-item">
                        <div class="d-flex justify-content-between"><span><span class="badge text-bg-<?= $tone[$ev['to_status']] ?? 'secondary' ?>"><?= e(__('fcod_' . $ev['to_status'])) ?></span><?= $ev['amount'] !== null ? ' ' . e(money($ev['amount'])) : '' ?></span><span class="text-muted"><?= e(dt($ev['created_at'], 'd M Y, h:i A')) ?></span></div>
                        <?php if ($ev['holder_name']): ?><div><?= e(__('fin_holder')) ?>: <?= e($ev['holder_name']) ?></div><?php endif; ?>
                        <?php if ($ev['note']): ?><div class="text-muted"><?= e($ev['note']) ?></div><?php endif; ?>
                        <div class="text-muted"><?= e($ev['by_name'] ?? __('fin_system')) ?></div>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</div>
