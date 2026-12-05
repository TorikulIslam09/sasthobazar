<?php
/** Ledger. Vars: $f, $rows, $pg, $accounts */
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h4 mb-0"><i class="bi bi-list-columns-reverse"></i> <?= e(__('fin_transactions')) ?></h1>
        <div class="small text-muted"><?= e(__('fin_ledger_help')) ?></div>
    </div>
    <?php if (can('fin_reports.view')): ?><a class="btn btn-outline-secondary btn-sm" href="<?= e(url('admin/finance/reports/cashflow?from=' . $f['from'] . '&to=' . $f['to'])) ?>"><i class="bi bi-download"></i> <?= e(__('rp_cashflow')) ?></a><?php endif; ?>
</div>
<?= View::partial('admin/finance/_nav', ['active' => 'transactions']) ?>

<form method="get" class="card border-0 shadow-sm mb-3 d-print-none">
    <div class="card-body row g-2 align-items-end">
        <div class="col-6 col-md-2"><label class="form-label small mb-1"><?= e(__('from')) ?></label><input class="form-control form-control-sm" type="date" name="from" value="<?= e($f['from']) ?>"></div>
        <div class="col-6 col-md-2"><label class="form-label small mb-1"><?= e(__('to')) ?></label><input class="form-control form-control-sm" type="date" name="to" value="<?= e($f['to']) ?>"></div>
        <div class="col-6 col-md-2"><label class="form-label small mb-1"><?= e(__('type')) ?></label>
            <select class="form-select form-select-sm" name="type"><option value=""><?= e(__('all')) ?></option><?php foreach (FinLedger::TYPES as $t): ?><option value="<?= $t ?>" <?= $f['type'] === $t ? 'selected' : '' ?>><?= e(__('fin_tt_' . $t)) ?></option><?php endforeach; ?></select></div>
        <div class="col-6 col-md-2"><label class="form-label small mb-1"><?= e(__('fin_account')) ?></label>
            <select class="form-select form-select-sm" name="account"><option value=""><?= e(__('all')) ?></option><?php foreach ($accounts as $a): ?><option value="<?= (int) $a['id'] ?>" <?= (int) $f['account'] === (int) $a['id'] ? 'selected' : '' ?>><?= e($a['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-6 col-md-1"><label class="form-label small mb-1"><?= e(__('rp_method')) ?></label>
            <select class="form-select form-select-sm" name="method"><option value=""><?= e(__('all')) ?></option><?php foreach (FinLedger::METHODS as $m): ?><option value="<?= $m ?>" <?= $f['method'] === $m ? 'selected' : '' ?>><?= e(__('acc_pm_' . $m)) ?></option><?php endforeach; ?></select></div>
        <div class="col-6 col-md-2"><label class="form-label small mb-1"><?= e(__('search')) ?></label><input class="form-control form-control-sm" name="q" value="<?= e($f['q']) ?>" placeholder="<?= e(__('fin_search_txn')) ?>"></div>
        <div class="col-12 col-md-1"><button class="btn btn-brand btn-sm w-100"><i class="bi bi-funnel"></i></button></div>
    </div>
</form>

<div class="card border-0 shadow-sm">
    <?= View::partial('admin/finance/_txn_table', ['rows' => $rows, 'actions' => true]) ?>
</div>
<div class="d-flex justify-content-between align-items-center mt-2 small text-muted">
    <span><?= e(__('showing', ['from' => num($pg->from()), 'to' => num($pg->to()), 'total' => num($pg->total)])) ?></span>
    <?= $pg->links() ?>
</div>
<p class="small text-muted mt-2"><i class="bi bi-shield-check"></i> <?= e(__('fin_no_delete_note')) ?></p>
