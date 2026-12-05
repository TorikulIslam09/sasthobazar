<?php
/** Investments list. Vars: $f, $res, $pg, $investors, $allTime */
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h4 mb-0"><i class="bi bi-piggy-bank"></i> <?= e(__('fin_investments')) ?></h1>
        <div class="small text-muted"><?= e(__('fin_investments_help')) ?></div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if (can('investments.create')): ?>
            <a class="btn btn-brand btn-sm" href="<?= e(url('admin/finance/investments/create')) ?>"><i class="bi bi-plus-circle"></i> <?= e(__('fin_add_investment')) ?></a>
            <a class="btn btn-outline-warning btn-sm" href="<?= e(url('admin/finance/investments/create?kind=withdrawal')) ?>"><i class="bi bi-box-arrow-up"></i> <?= e(__('fin_add_withdrawal')) ?></a>
        <?php endif; ?>
        <?php if (can('fin_reports.view')): ?><a class="btn btn-outline-secondary btn-sm" href="<?= e(url('admin/finance/reports/investments?from=' . $f['from'] . '&to=' . $f['to'])) ?>"><i class="bi bi-download"></i> <?= e(__('export')) ?></a><?php endif; ?>
    </div>
</div>
<?= View::partial('admin/finance/_nav', ['active' => 'investments']) ?>

<div class="row g-3 mb-3">
    <?php foreach ([['fin_total_investment', (float) $allTime['invested'] - (float) $allTime['withdrawn'], 'fin_all_time'], ['fin_invested', $res['sum_in'], 'fin_filtered'], ['fin_withdrawn', $res['sum_out'], 'fin_filtered'], ['rp_count', null, 'fin_filtered']] as [$l, $v, $sub]): ?>
        <div class="col-6 col-md-3"><div class="card stat-card border-0 shadow-sm h-100"><div class="card-body"><div class="small text-muted"><?= e(__($l)) ?> <span class="text-muted">(<?= e(__($sub)) ?>)</span></div>
            <div class="fs-5 fw-semibold"><?= $v === null ? e(num($res['total'])) : e(money($v)) ?></div></div></div></div>
    <?php endforeach; ?>
</div>

<form method="get" class="card border-0 shadow-sm mb-3">
    <div class="card-body row g-2 align-items-end">
        <div class="col-6 col-md-2"><label class="form-label small mb-1"><?= e(__('from')) ?></label><input class="form-control form-control-sm" type="date" name="from" value="<?= e($f['from'] === '2000-01-01' ? '' : $f['from']) ?>"></div>
        <div class="col-6 col-md-2"><label class="form-label small mb-1"><?= e(__('to')) ?></label><input class="form-control form-control-sm" type="date" name="to" value="<?= e($f['to']) ?>"></div>
        <div class="col-6 col-md-2"><label class="form-label small mb-1"><?= e(__('fin_investor')) ?></label>
            <select class="form-select form-select-sm" name="investor"><option value=""><?= e(__('all')) ?></option><?php foreach ($investors as $i): ?><option value="<?= (int) $i['id'] ?>" <?= (int) $f['investor'] === (int) $i['id'] ? 'selected' : '' ?>><?= e($i['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-6 col-md-2"><label class="form-label small mb-1"><?= e(__('rp_method')) ?></label>
            <select class="form-select form-select-sm" name="method"><option value=""><?= e(__('all')) ?></option><?php foreach (FinLedger::METHODS as $m): ?><option value="<?= $m ?>" <?= $f['method'] === $m ? 'selected' : '' ?>><?= e(__('acc_pm_' . $m)) ?></option><?php endforeach; ?></select></div>
        <div class="col-6 col-md-1"><label class="form-label small mb-1"><?= e(__('type')) ?></label>
            <select class="form-select form-select-sm" name="kind"><option value=""><?= e(__('all')) ?></option><?php foreach (['investment', 'withdrawal'] as $k): ?><option value="<?= $k ?>" <?= $f['kind'] === $k ? 'selected' : '' ?>><?= e(__('fin_kind_' . $k)) ?></option><?php endforeach; ?></select></div>
        <div class="col-6 col-md-1"><label class="form-label small mb-1"><?= e(__('status')) ?></label>
            <select class="form-select form-select-sm" name="status"><option value=""><?= e(__('all')) ?></option><?php foreach (['confirmed', 'reversed'] as $s): ?><option value="<?= $s ?>" <?= $f['status'] === $s ? 'selected' : '' ?>><?= e(__('fin_is_' . $s)) ?></option><?php endforeach; ?></select></div>
        <div class="col-8 col-md-1"><label class="form-label small mb-1"><?= e(__('search')) ?></label><input class="form-control form-control-sm" name="q" value="<?= e($f['q']) ?>"></div>
        <div class="col-4 col-md-1"><button class="btn btn-brand btn-sm w-100"><i class="bi bi-funnel"></i></button></div>
    </div>
</form>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0 small">
            <thead class="table-light"><tr><th><?= e(__('date')) ?></th><th><?= e(__('fin_record_no')) ?></th><th><?= e(__('fin_investor')) ?></th><th><?= e(__('type')) ?></th><th><?= e(__('rp_method')) ?></th><th><?= e(__('fin_account')) ?></th><th><?= e(__('fin_txn_ref')) ?></th><th class="text-end"><?= e(__('amount')) ?></th><th><?= e(__('status')) ?></th><th><?= e(__('fin_created_by')) ?></th><th></th></tr></thead>
            <tbody>
            <?php if (!$res['rows']): ?><tr><td colspan="11" class="text-center text-muted py-4"><?= e(__('no_records')) ?></td></tr><?php endif; ?>
            <?php foreach ($res['rows'] as $r): ?>
                <tr class="<?= $r['status'] === 'reversed' ? 'text-muted' : '' ?>">
                    <td class="text-nowrap"><?= e(dt($r['invest_date'], 'd M Y')) ?></td>
                    <td class="text-nowrap"><a href="<?= e(url('admin/finance/investments/' . (int) $r['id'])) ?>"><?= e($r['investment_no']) ?></a><?= $r['receipt_path'] ? ' <i class="bi bi-paperclip" title="' . e(__('fin_receipt')) . '"></i>' : '' ?></td>
                    <td><a class="text-decoration-none" href="<?= e(url('admin/finance/investors/' . (int) $r['investor_id'])) ?>"><?= e($r['investor_name']) ?></a><div class="text-muted"><?= e($r['investor_phone']) ?></div></td>
                    <td><span class="badge text-bg-<?= $r['kind'] === 'withdrawal' ? 'warning' : 'primary' ?>"><?= e(__('fin_kind_' . $r['kind'])) ?></span></td>
                    <td><?= e(__('acc_pm_' . $r['payment_method'])) ?></td>
                    <td><?= e($r['account_name']) ?></td>
                    <td class="text-break"><?= e($r['reference'] ?? '') ?></td>
                    <td class="text-end text-nowrap fw-semibold"><?= e(money($r['amount'])) ?></td>
                    <td><span class="badge text-bg-<?= $r['status'] === 'confirmed' ? 'success' : 'secondary' ?>"><?= e(__('fin_is_' . $r['status'])) ?></span></td>
                    <td class="text-nowrap"><?= e($r['created_name'] ?? '') ?></td>
                    <td class="text-end"><a class="btn btn-outline-secondary btn-sm py-0" href="<?= e(url('admin/finance/investments/' . (int) $r['id'])) ?>"><i class="bi bi-eye"></i></a></td>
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
