<?php
/** Expenses list. Vars: $f, $res, $pg, $categories, $accounts, $byCategory, $pendingAll */
$tone = ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger', 'reversed' => 'secondary'];
$canApprove = can('expenses.approve');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h4 mb-0"><i class="bi bi-wallet2"></i> <?= e(__('fin_expenses')) ?></h1>
        <div class="small text-muted"><?= e(__('fin_expenses_help')) ?></div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if (can('expenses.create')): ?><a class="btn btn-brand btn-sm" href="<?= e(url('admin/finance/expenses/create')) ?>"><i class="bi bi-plus-circle"></i> <?= e(__('fin_add_expense')) ?></a><?php endif; ?>
        <?php if ($pendingAll): ?><a class="btn btn-outline-warning btn-sm" href="<?= e(url('admin/finance/expenses?status=pending&from=2000-01-01')) ?>"><i class="bi bi-hourglass-split"></i> <?= e(__('fin_waiting_approval')) ?> <span class="badge text-bg-warning"><?= e(num($pendingAll)) ?></span></a><?php endif; ?>
        <?php if (can('fin_reports.view')): ?><a class="btn btn-outline-secondary btn-sm" href="<?= e(url('admin/finance/reports/expenses?from=' . $f['from'] . '&to=' . $f['to'])) ?>"><i class="bi bi-download"></i> <?= e(__('export')) ?></a><?php endif; ?>
    </div>
</div>
<?= View::partial('admin/finance/_nav', ['active' => 'expenses']) ?>

<form method="get" class="card border-0 shadow-sm mb-3">
    <div class="card-body row g-2 align-items-end">
        <div class="col-6 col-md-2"><label class="form-label small mb-1"><?= e(__('from')) ?></label><input class="form-control form-control-sm" type="date" name="from" value="<?= e($f['from']) ?>"></div>
        <div class="col-6 col-md-2"><label class="form-label small mb-1"><?= e(__('to')) ?></label><input class="form-control form-control-sm" type="date" name="to" value="<?= e($f['to']) ?>"></div>
        <div class="col-6 col-md-2"><label class="form-label small mb-1"><?= e(__('category')) ?></label>
            <select class="form-select form-select-sm" name="category"><option value=""><?= e(__('all')) ?></option><?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>" <?= (int) $f['category'] === (int) $c['id'] ? 'selected' : '' ?>><?= e(tr($c['name_bn'], $c['name_en'])) ?></option><?php endforeach; ?></select></div>
        <div class="col-6 col-md-1"><label class="form-label small mb-1"><?= e(__('rp_method')) ?></label>
            <select class="form-select form-select-sm" name="method"><option value=""><?= e(__('all')) ?></option><?php foreach (FinLedger::METHODS as $m): ?><option value="<?= $m ?>" <?= $f['method'] === $m ? 'selected' : '' ?>><?= e(__('acc_pm_' . $m)) ?></option><?php endforeach; ?></select></div>
        <div class="col-6 col-md-2"><label class="form-label small mb-1"><?= e(__('fin_account')) ?></label>
            <select class="form-select form-select-sm" name="account"><option value=""><?= e(__('all')) ?></option><?php foreach ($accounts as $a): ?><option value="<?= (int) $a['id'] ?>" <?= (int) $f['account'] === (int) $a['id'] ? 'selected' : '' ?>><?= e($a['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-6 col-md-1"><label class="form-label small mb-1"><?= e(__('status')) ?></label>
            <select class="form-select form-select-sm" name="status"><option value=""><?= e(__('all')) ?></option><?php foreach (Expense::STATUSES as $s): ?><option value="<?= $s ?>" <?= $f['status'] === $s ? 'selected' : '' ?>><?= e(__('fexp_' . $s)) ?></option><?php endforeach; ?></select></div>
        <div class="col-8 col-md-1"><label class="form-label small mb-1"><?= e(__('search')) ?></label><input class="form-control form-control-sm" name="q" value="<?= e($f['q']) ?>"></div>
        <div class="col-4 col-md-1"><button class="btn btn-brand btn-sm w-100"><i class="bi bi-funnel"></i></button></div>
    </div>
</form>

<div class="row g-3 mb-3">
    <div class="col-md-4">
        <div class="row g-3">
            <div class="col-6 col-md-12"><div class="card stat-card border-0 shadow-sm"><div class="card-body"><div class="small text-muted"><?= e(__('fin_approved_total')) ?></div><div class="fs-5 fw-semibold text-danger"><?= e(money($res['approved'])) ?></div></div></div></div>
            <div class="col-6 col-md-12"><div class="card stat-card border-0 shadow-sm"><div class="card-body"><div class="small text-muted"><?= e(__('fin_pending_total')) ?></div><div class="fs-5 fw-semibold text-warning"><?= e(money($res['pending'])) ?></div></div></div></div>
        </div>
    </div>
    <div class="col-md-8">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-semibold small"><?= e(__('rp_by_category')) ?> (<?= e(__('fexp_approved')) ?>)</div>
            <div class="card-body py-2">
                <?php if (!$byCategory): ?><div class="text-muted small py-3 text-center"><?= e(__('fin_no_data')) ?></div><?php endif; ?>
                <?php $max = max(array_map('floatval', array_column($byCategory, 'amount')) ?: [1]); foreach ($byCategory as $c): ?>
                    <div class="d-flex align-items-center gap-2 small mb-1">
                        <div class="text-truncate" style="width: 38%"><?= e(tr($c['name_bn'], $c['name_en'])) ?></div>
                        <div class="flex-grow-1"><div class="progress" style="height: 8px"><div class="progress-bar bg-danger" style="width: <?= round((float) $c['amount'] / $max * 100) ?>%"></div></div></div>
                        <div class="text-end text-nowrap" style="width: 26%"><?= e(money($c['amount'])) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0 small">
            <thead class="table-light"><tr><th><?= e(__('date')) ?></th><th><?= e(__('fin_record_no')) ?></th><th><?= e(__('fin_exp_title')) ?></th><th><?= e(__('category')) ?></th><th><?= e(__('fin_paid_to')) ?></th><th><?= e(__('rp_method')) ?> / <?= e(__('fin_account')) ?></th><th class="text-end"><?= e(__('amount')) ?></th><th><?= e(__('status')) ?></th><th><?= e(__('fin_added_by')) ?></th><th></th></tr></thead>
            <tbody>
            <?php if (!$res['rows']): ?><tr><td colspan="10" class="text-center text-muted py-4"><?= e(__('no_records')) ?></td></tr><?php endif; ?>
            <?php foreach ($res['rows'] as $r): ?>
                <tr class="<?= $r['status'] === 'reversed' ? 'text-muted' : '' ?>">
                    <td class="text-nowrap"><?= e(dt($r['entry_date'], 'd M Y')) ?></td>
                    <td class="text-nowrap"><a href="<?= e(url('admin/finance/expenses/' . (int) $r['id'])) ?>"><?= e($r['entry_no']) ?></a><?= $r['receipt_path'] ? ' <i class="bi bi-paperclip" title="' . e(__('fin_receipt')) . '"></i>' : '' ?></td>
                    <td class="text-break"><?= e($r['title'] ?: ($r['description'] ?? '')) ?></td>
                    <td><?= e(tr($r['name_bn'], $r['name_en'])) ?><?= (int) $r['in_pnl'] ? '' : ' <span class="badge text-bg-light" title="' . e(__('fin_note_product_purchase')) . '">' . e(__('fin_not_in_pl')) . '</span>' ?></td>
                    <td><?= e($r['paid_to'] ?? '') ?></td>
                    <td><?= e(__('acc_pm_' . $r['payment_method'])) ?><div class="text-muted"><?= e($r['account_name'] ?? '—') ?></div></td>
                    <td class="text-end text-nowrap fw-semibold"><?= e(money($r['amount'])) ?></td>
                    <td><span class="badge text-bg-<?= $tone[$r['status']] ?>"><?= e(__('fexp_' . $r['status'])) ?></span></td>
                    <td class="text-nowrap"><?= e($r['created_name'] ?? '') ?></td>
                    <td class="text-end text-nowrap">
                        <?php if ($r['status'] === 'pending' && $canApprove): ?>
                            <form method="post" action="<?= e(url('admin/finance/expenses/' . (int) $r['id'] . '/approve')) ?>" class="d-inline" data-confirm="<?= e(__('fin_approve_confirm', ['amount' => money($r['amount'])])) ?>">
                                <?= csrf_field() ?><input type="hidden" name="back" value="list">
                                <button class="btn btn-success btn-sm py-0" title="<?= e(__('fin_approve')) ?>"><i class="bi bi-check2"></i></button>
                            </form>
                        <?php endif; ?>
                        <a class="btn btn-outline-secondary btn-sm py-0" href="<?= e(url('admin/finance/expenses/' . (int) $r['id'])) ?>"><i class="bi bi-eye"></i></a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<div class="d-flex justify-content-between align-items-center mt-2 small text-muted">
    <span><?= e(__('showing', ['from' => num($pg->from()), 'to' => num($pg->to()), 'total' => num($pg->total)])) ?></span>
    <?= $pg->links() ?>
</div>
