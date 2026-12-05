<?php
/** One investor: totals, history, edit. Vars: $i, $history, $input, $errors */
$err = static fn(string $k) => isset($errors[$k]) ? '<div class="invalid-feedback d-block">' . e($errors[$k]) . '</div>' : '';
$val = static fn(string $k) => (string) ($input[$k] ?? '');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h4 mb-0"><i class="bi bi-person-vcard"></i> <?= e($i['name']) ?> <?php if (!(int) $i['is_active']): ?><span class="badge text-bg-secondary"><?= e(__('inactive')) ?></span><?php endif; ?></h1>
        <div class="small text-muted"><?= e($i['phone']) ?><?= $i['email'] ? ' · ' . e($i['email']) : '' ?><?= $i['address'] ? ' · ' . e($i['address']) : '' ?></div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if (can('investments.create') && (int) $i['is_active']): ?>
            <a class="btn btn-brand btn-sm" href="<?= e(url('admin/finance/investments/create?investor=' . (int) $i['id'])) ?>"><i class="bi bi-plus-circle"></i> <?= e(__('fin_add_investment')) ?></a>
            <?php if ($i['balance'] > 0): ?><a class="btn btn-outline-warning btn-sm" href="<?= e(url('admin/finance/investments/create?kind=withdrawal&investor=' . (int) $i['id'])) ?>"><i class="bi bi-box-arrow-up"></i> <?= e(__('fin_add_withdrawal')) ?></a><?php endif; ?>
        <?php endif; ?>
        <?php if (can('investors.edit')): ?><button class="btn btn-outline-secondary btn-sm" data-bs-toggle="collapse" data-bs-target="#fEdit"><i class="bi bi-pencil"></i> <?= e(__('edit')) ?></button><?php endif; ?>
        <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('admin/finance/investors')) ?>"><i class="bi bi-arrow-left"></i> <?= e(__('back')) ?></a>
    </div>
</div>
<?= View::partial('admin/finance/_nav', ['active' => 'investors']) ?>

<?php if (can('investors.edit')): ?>
    <form method="post" action="<?= e(url('admin/finance/investors')) ?>" class="collapse card border-0 shadow-sm mb-3 <?= $errors ? 'show' : '' ?>" id="fEdit" novalidate>
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $i['id'] ?>">
        <div class="card-body row g-2">
            <div class="col-md-4"><label class="form-label small mb-1"><?= e(__('fin_full_name')) ?> *</label><input class="form-control form-control-sm" name="name" maxlength="150" value="<?= e($val('name')) ?>"><?= $err('name') ?></div>
            <div class="col-md-4"><label class="form-label small mb-1"><?= e(__('phone')) ?> *</label><input class="form-control form-control-sm" name="phone" maxlength="20" value="<?= e($val('phone')) ?>"><?= $err('phone') ?></div>
            <div class="col-md-4"><label class="form-label small mb-1"><?= e(__('email')) ?></label><input class="form-control form-control-sm" type="email" name="email" maxlength="150" value="<?= e($val('email')) ?>"><?= $err('email') ?></div>
            <div class="col-md-6"><label class="form-label small mb-1"><?= e(__('address')) ?></label><input class="form-control form-control-sm" name="address" maxlength="255" value="<?= e($val('address')) ?>"></div>
            <div class="col-md-6"><label class="form-label small mb-1"><?= e(__('notes')) ?></label><textarea class="form-control form-control-sm" name="notes" rows="1" maxlength="2000"><?= e($val('notes')) ?></textarea></div>
            <div class="col-12 form-check ms-2"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="iActive" <?= $val('is_active') ? 'checked' : '' ?>><label class="form-check-label small" for="iActive"><?= e(__('active')) ?></label></div>
        </div>
        <div class="card-footer bg-white"><button class="btn btn-brand btn-sm"><i class="bi bi-check2"></i> <?= e(__('save')) ?></button></div>
    </form>
<?php endif; ?>

<div class="row g-3 mb-3">
    <?php foreach ([['fin_total_invested', $i['invested'], 'text-success'], ['fin_total_withdrawn', $i['withdrawn'], 'text-warning'], ['fin_balance', $i['balance'], ''], ['rp_count', null, '']] as [$l, $v, $cls]): ?>
        <div class="col-6 col-md-3"><div class="card stat-card border-0 shadow-sm h-100"><div class="card-body"><div class="small text-muted"><?= e(__($l)) ?></div>
            <div class="fs-5 fw-semibold <?= $cls ?>"><?= $v === null ? e(num((int) $i['records'])) : e(money($v)) ?></div></div></div></div>
    <?php endforeach; ?>
</div>
<?php if ($i['notes']): ?><div class="alert alert-light small"><i class="bi bi-sticky"></i> <?= nl2br(e($i['notes'])) ?></div><?php endif; ?>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white fw-semibold small"><?= e(__('fin_investment_history')) ?></div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0 small">
            <thead class="table-light"><tr><th><?= e(__('date')) ?></th><th><?= e(__('fin_record_no')) ?></th><th><?= e(__('type')) ?></th><th><?= e(__('rp_method')) ?></th><th><?= e(__('fin_account')) ?></th><th><?= e(__('fin_txn_ref')) ?></th><th><?= e(__('fin_purpose')) ?></th><th class="text-end"><?= e(__('amount')) ?></th><th><?= e(__('status')) ?></th></tr></thead>
            <tbody>
            <?php if (!$history): ?><tr><td colspan="9" class="text-center text-muted py-4"><?= e(__('no_records')) ?></td></tr><?php endif; ?>
            <?php foreach ($history as $h): ?>
                <tr class="<?= $h['status'] === 'reversed' ? 'text-muted' : '' ?>">
                    <td class="text-nowrap"><?= e(dt($h['invest_date'], 'd M Y')) ?></td>
                    <td><a href="<?= e(url('admin/finance/investments/' . (int) $h['id'])) ?>"><?= e($h['investment_no']) ?></a></td>
                    <td><span class="badge text-bg-<?= $h['kind'] === 'withdrawal' ? 'warning' : 'primary' ?>"><?= e(__('fin_kind_' . $h['kind'])) ?></span></td>
                    <td><?= e(__('acc_pm_' . $h['payment_method'])) ?></td>
                    <td><?= e($h['account_name']) ?></td>
                    <td><?= e($h['reference'] ?? '') ?></td>
                    <td class="text-break"><?= e($h['purpose'] ?? '') ?></td>
                    <td class="text-end text-nowrap fw-semibold <?= $h['kind'] === 'withdrawal' ? 'text-warning' : 'text-success' ?>"><?= $h['kind'] === 'withdrawal' ? '−' : '+' ?><?= e(money($h['amount'])) ?></td>
                    <td><span class="badge text-bg-<?= $h['status'] === 'confirmed' ? 'success' : 'secondary' ?>"><?= e(__('fin_is_' . $h['status'])) ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
