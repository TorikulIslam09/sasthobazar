<?php
/** COD collections. Vars: $f, $dated, $res, $pg, $totals, $couriers, $holders, $byCourier, $periods, $staff, $accounts */
$tone = ['pending' => 'secondary', 'collected' => 'warning', 'submitted' => 'info', 'deposited' => 'primary', 'reconciled' => 'success', 'cancelled' => 'light'];
$canEdit = can('cod_collections.edit');
$qs = http_build_query(array_filter(['status' => $f['status'], 'courier' => $f['courier'], 'holder' => $f['holder'], 'q' => $f['q'], 'from' => $dated ? $f['from'] : '', 'to' => $dated ? $f['to'] : '']));
$status = $f['status'];
$amountOf = static fn(array $r) => in_array($r['status'], ['pending', 'cancelled'], true) ? (float) $r['cod_amount'] : ($r['status'] === 'collected' ? (float) $r['collected_amount'] : (float) $r['handover_amount']);
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h4 mb-0"><i class="bi bi-cash-stack"></i> <?= e(__('fin_cod_title')) ?></h1>
        <div class="small text-muted"><?= e(__('fin_cod_help')) ?></div>
    </div>
    <?php if (can('fin_reports.view')): ?>
        <div class="d-flex gap-2">
            <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('admin/finance/reports/codcollections')) ?>"><i class="bi bi-download"></i> <?= e(__('rp_codcollections')) ?></a>
            <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('admin/finance/reports/codcouriers')) ?>"><i class="bi bi-truck"></i> <?= e(__('rp_codcouriers')) ?></a>
        </div>
    <?php endif; ?>
</div>
<?= View::partial('admin/finance/_nav', ['active' => 'cod']) ?>

<!-- status pipeline: click a step to filter -->
<div class="row g-2 mb-3">
    <?php foreach (['pending', 'collected', 'submitted', 'deposited', 'reconciled'] as $i => $s): $t = $totals[$s]; ?>
        <div class="col">
            <a class="card border-0 shadow-sm h-100 text-reset text-decoration-none <?= $status === $s ? 'border border-2 border-primary' : '' ?>" href="<?= e(url('admin/finance/cod?status=' . $s)) ?>">
                <div class="card-body py-2">
                    <div class="small text-muted text-nowrap"><span class="badge rounded-pill text-bg-<?= $tone[$s] ?>"><?= $i + 1 ?></span> <?= e(__('fcod_' . $s)) ?></div>
                    <div class="fw-semibold"><?= e(money($t['amount'])) ?></div>
                    <div class="small text-muted"><?= e(__('fin_n_parcels', ['n' => num($t['n'])])) ?></div>
                </div>
            </a>
        </div>
    <?php endforeach; ?>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-semibold small"><?= e(__('fin_cod_collected')) ?></div>
            <ul class="list-group list-group-flush small">
                <?php foreach (['today' => 'rp_preset_today', 'week' => 'rp_preset_last_7', 'month' => 'rp_preset_this_month'] as $k => $l): ?>
                    <li class="list-group-item d-flex justify-content-between"><span><?= e(__($l)) ?></span><strong><?= e(money($periods[$k])) ?></strong></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-semibold small"><i class="bi bi-truck"></i> <?= e(__('fin_with_courier')) ?></div>
            <ul class="list-group list-group-flush small">
                <?php if (!$byCourier): ?><li class="list-group-item text-muted"><?= e(__('fin_nothing_held')) ?></li><?php endif; ?>
                <?php foreach ($byCourier as $b): ?>
                    <li class="list-group-item d-flex justify-content-between"><a class="text-decoration-none" href="<?= e(url('admin/finance/cod?status=collected&courier=' . ($b['courier_id'] ?: 'own'))) ?>"><?= e($b['name']) ?> <span class="text-muted">(<?= e(num($b['n'])) ?>)</span></a><strong><?= e(money($b['amount'])) ?></strong></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-semibold small"><i class="bi bi-person-badge"></i> <?= e(__('fin_held_by_staff')) ?></div>
            <ul class="list-group list-group-flush small">
                <?php if (!$holders): ?><li class="list-group-item text-muted"><?= e(__('fin_nothing_held')) ?></li><?php endif; ?>
                <?php foreach ($holders as $h): ?>
                    <li class="list-group-item d-flex justify-content-between"><a class="text-decoration-none" href="<?= e(url('admin/finance/cod?status=submitted&holder=' . (int) $h['id'])) ?>"><?= e($h['name']) ?> <span class="text-muted">(<?= e(num($h['n'])) ?>)</span></a><strong><?= e(money($h['amount'])) ?></strong></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</div>

<form method="get" class="card border-0 shadow-sm mb-3">
    <div class="card-body row g-2 align-items-end">
        <div class="col-6 col-md-2"><label class="form-label small mb-1"><?= e(__('status')) ?></label>
            <select class="form-select form-select-sm" name="status"><option value=""><?= e(__('fin_all_active')) ?></option><?php foreach (CodCollection::STATUSES as $s): ?><option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= e(__('fcod_' . $s)) ?></option><?php endforeach; ?></select></div>
        <div class="col-6 col-md-2"><label class="form-label small mb-1"><?= e(__('courier')) ?></label>
            <select class="form-select form-select-sm" name="courier"><option value=""><?= e(__('all')) ?></option><option value="own" <?= $f['courier'] === 'own' ? 'selected' : '' ?>><?= e(__('own_delivery')) ?></option>
                <?php foreach ($couriers as $c): if ($c['code'] === 'self') { continue; } ?><option value="<?= (int) $c['id'] ?>" <?= (string) $f['courier'] === (string) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-6 col-md-2"><label class="form-label small mb-1"><?= e(__('fin_collected_from')) ?></label><input class="form-control form-control-sm" type="date" name="from" value="<?= e($dated ? $f['from'] : '') ?>"></div>
        <div class="col-6 col-md-2"><label class="form-label small mb-1"><?= e(__('to')) ?></label><input class="form-control form-control-sm" type="date" name="to" value="<?= e($dated ? $f['to'] : '') ?>"></div>
        <div class="col-8 col-md-3"><label class="form-label small mb-1"><?= e(__('search')) ?></label><input class="form-control form-control-sm" name="q" value="<?= e($f['q']) ?>" placeholder="<?= e(__('fin_search_cod')) ?>"></div>
        <div class="col-4 col-md-1"><button class="btn btn-brand btn-sm w-100"><i class="bi bi-funnel"></i></button></div>
    </div>
</form>

<form method="post" id="codForm">
    <?= csrf_field() ?><input type="hidden" name="return_qs" value="<?= e($qs) ?>">
    <?php if ($canEdit && in_array($status, ['collected', 'submitted', 'deposited'], true)): ?>
        <div class="card border-0 shadow-sm mb-3 border-start border-4 border-primary">
            <div class="card-body row g-2 align-items-end">
                <?php if ($status === 'collected'): ?>
                    <div class="col-12 small"><i class="bi bi-arrow-right-circle"></i> <strong><?= e(__('fin_step_handover')) ?></strong> — <?= e(__('fin_step_handover_help')) ?></div>
                    <div class="col-6 col-md-3"><label class="form-label small mb-1"><?= e(__('fin_received_by')) ?> *</label>
                        <select class="form-select form-select-sm" name="received_by"><?php foreach ($staff as $s): ?><option value="<?= (int) $s['id'] ?>" <?= (int) $s['id'] === (int) Auth::id() ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
                    <div class="col-6 col-md-2"><label class="form-label small mb-1"><?= e(__('date')) ?></label><input class="form-control form-control-sm" type="date" name="date" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>"></div>
                    <div class="col-6 col-md-2"><label class="form-label small mb-1"><?= e(__('rp_method')) ?></label>
                        <select class="form-select form-select-sm" name="method"><?php foreach (FinLedger::METHODS as $m): ?><option value="<?= $m ?>"><?= e(__('acc_pm_' . $m)) ?></option><?php endforeach; ?></select></div>
                    <div class="col-6 col-md-2"><label class="form-label small mb-1"><?= e(__('fin_txn_ref')) ?></label><input class="form-control form-control-sm" name="reference" maxlength="100" placeholder="<?= e(__('fin_courier_ref_ph')) ?>"></div>
                    <div class="col-6 col-md-2"><label class="form-label small mb-1"><?= e(__('fin_amount_received')) ?></label><input class="form-control form-control-sm" name="amount" inputmode="decimal" placeholder="<?= e(__('fin_full_amount')) ?>" data-cod-amount></div>
                    <div class="col-6 col-md-1"><button class="btn btn-brand btn-sm w-100" formaction="<?= e(url('admin/finance/cod/handover')) ?>" data-confirm="<?= e(__('fin_confirm_handover')) ?>"><?= e(__('save')) ?></button></div>
                    <input type="hidden" name="note" value="">
                <?php elseif ($status === 'submitted'): ?>
                    <div class="col-12 small"><i class="bi bi-bank"></i> <strong><?= e(__('fin_step_deposit')) ?></strong> — <?= e(__('fin_step_deposit_help')) ?></div>
                    <div class="col-6 col-md-3"><label class="form-label small mb-1"><?= e(__('fin_deposit_into')) ?> *</label>
                        <select class="form-select form-select-sm" name="account_id"><?php foreach ($accounts as $a): ?><option value="<?= (int) $a['id'] ?>"><?= e($a['name']) ?></option><?php endforeach; ?></select></div>
                    <div class="col-6 col-md-2"><label class="form-label small mb-1"><?= e(__('date')) ?></label><input class="form-control form-control-sm" type="date" name="date" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>"></div>
                    <div class="col-6 col-md-3"><label class="form-label small mb-1"><?= e(__('fin_deposit_slip')) ?></label><input class="form-control form-control-sm" name="reference" maxlength="100"></div>
                    <div class="col-6 col-md-3"><label class="form-label small mb-1"><?= e(__('notes')) ?></label><input class="form-control form-control-sm" name="note" maxlength="200"></div>
                    <div class="col-12 col-md-1"><button class="btn btn-brand btn-sm w-100" formaction="<?= e(url('admin/finance/cod/deposit')) ?>" data-confirm="<?= e(__('fin_confirm_deposit')) ?>"><?= e(__('save')) ?></button></div>
                <?php else: ?>
                    <div class="col-md-10 small"><i class="bi bi-check2-all"></i> <strong><?= e(__('fin_step_reconcile')) ?></strong> — <?= e(__('fin_step_reconcile_help')) ?></div>
                    <div class="col-md-2"><button class="btn btn-success btn-sm w-100" formaction="<?= e(url('admin/finance/cod/reconcile')) ?>"><i class="bi bi-check2-all"></i> <?= e(__('fin_reconcile')) ?></button></div>
                <?php endif; ?>
                <div class="col-12 small text-muted"><?= e(__('fin_selected')) ?>: <strong data-cod-sel>0</strong> · <strong data-cod-sum><?= e(money(0)) ?></strong></div>
            </div>
        </div>
    <?php elseif ($canEdit): ?>
        <div class="alert alert-light small border"><i class="bi bi-hand-index"></i> <?= e(__('fin_cod_pick_step')) ?></div>
    <?php endif; ?>

    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0 small">
                <thead class="table-light"><tr>
                    <?php if ($canEdit && in_array($status, ['collected', 'submitted', 'deposited'], true)): ?><th style="width: 28px"><input class="form-check-input" type="checkbox" data-cod-all aria-label="<?= e(__('all')) ?>"></th><?php endif; ?>
                    <th><?= e(__('order')) ?></th><th><?= e(__('customer')) ?></th><th><?= e(__('fin_courier_person')) ?></th><th><?= e(__('fin_holder')) ?></th>
                    <th class="text-end"><?= e(__('fin_cod_amount')) ?></th><th class="text-end"><?= e(__('fin_handover')) ?></th><th><?= e(__('fin_collected_on')) ?></th><th><?= e(__('fin_received_on')) ?></th><th><?= e(__('status')) ?></th><th></th>
                </tr></thead>
                <tbody>
                <?php if (!$res['rows']): ?><tr><td colspan="11" class="text-center text-muted py-4"><?= e(__('no_records')) ?></td></tr><?php endif; ?>
                <?php foreach ($res['rows'] as $r): ?>
                    <tr>
                        <?php if ($canEdit && in_array($status, ['collected', 'submitted', 'deposited'], true)): ?><td><input class="form-check-input" type="checkbox" name="ids[]" value="<?= (int) $r['id'] ?>" data-cod-amt="<?= e((string) $amountOf($r)) ?>" aria-label="<?= e($r['order_no']) ?>"></td><?php endif; ?>
                        <td class="text-nowrap"><a href="<?= e(url('admin/orders/' . (int) $r['order_id'])) ?>"><?= e($r['order_no']) ?></a></td>
                        <td><?= e($r['customer_name']) ?><div class="text-muted"><?= e($r['customer_phone']) ?></div></td>
                        <td><?= e($r['courier_name'] ?? __('own_delivery')) ?><?= $r['delivery_person'] ? '<div class="text-muted">' . e($r['delivery_person']) . '</div>' : '' ?></td>
                        <td><?= e($r['holder_name'] ?? '—') ?></td>
                        <td class="text-end text-nowrap"><?= e(money($r['cod_amount'])) ?><?= (float) $r['collected_amount'] > 0 && abs((float) $r['collected_amount'] - (float) $r['cod_amount']) >= 0.01 ? '<div class="text-danger">' . e(__('fin_collected_short', ['amount' => money($r['collected_amount'])])) . '</div>' : '' ?></td>
                        <td class="text-end text-nowrap"><?= (float) $r['handover_amount'] > 0 ? e(money($r['handover_amount'])) . ((float) $r['courier_fee'] > 0 ? '<div class="text-muted">' . e(__('fin_fee_x', ['amount' => money($r['courier_fee'])])) . '</div>' : '') : '—' ?></td>
                        <td class="text-nowrap"><?= $r['collected_at'] ? e(dt($r['collected_at'], 'd M Y')) : '—' ?></td>
                        <td class="text-nowrap"><?= $r['submitted_at'] ? e(dt($r['submitted_at'], 'd M Y')) : '—' ?><?= $r['payment_method'] ? '<div class="text-muted">' . e(__('acc_pm_' . $r['payment_method'])) . ($r['reference'] ? ' · ' . e($r['reference']) : '') . '</div>' : '' ?></td>
                        <td><span class="badge text-bg-<?= $tone[$r['status']] ?>"><?= e(__('fcod_' . $r['status'])) ?></span><?= $r['account_name'] ? '<div class="text-muted">' . e($r['account_name']) . '</div>' : '' ?></td>
                        <td class="text-end"><a class="btn btn-outline-secondary btn-sm py-0" href="<?= e(url('admin/finance/cod/' . (int) $r['id'])) ?>" title="<?= e(__('fin_timeline')) ?>"><i class="bi bi-clock-history"></i></a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</form>
<div class="d-flex justify-content-between align-items-center mt-2 small text-muted">
    <span><?= e(__('showing', ['from' => num($pg->from()), 'to' => num($pg->to()), 'total' => num($pg->total)])) ?></span>
    <?= $pg->links() ?>
</div>
<p class="small text-muted mt-2"><i class="bi bi-info-circle"></i> <?= e(__('fin_note_cod')) ?></p>
<script>
(function () {
    var form = document.getElementById('codForm');
    if (!form) return;
    var boxes = form.querySelectorAll('input[name="ids[]"]'), all = form.querySelector('[data-cod-all]');
    var sel = form.querySelector('[data-cod-sel]'), sum = form.querySelector('[data-cod-sum]');
    var isBn = (document.documentElement.lang || '').indexOf('bn') === 0, BN = '০১২৩৪৫৬৭৮৯';
    function fmt(n) { var s = '৳' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); return isBn ? s.replace(/[0-9]/g, function (d) { return BN[d]; }) : s; }
    function update() {
        var n = 0, t = 0;
        boxes.forEach(function (b) { if (b.checked) { n++; t += parseFloat(b.getAttribute('data-cod-amt')) || 0; } });
        if (sel) sel.textContent = isBn ? String(n).replace(/[0-9]/g, function (d) { return BN[d]; }) : n;
        if (sum) sum.textContent = fmt(t);
    }
    boxes.forEach(function (b) { b.addEventListener('change', update); });
    if (all) all.addEventListener('change', function () { boxes.forEach(function (b) { b.checked = all.checked; }); update(); });
})();
</script>
