<?php
/** Cash & bank accounts + transfer / other money in-out forms. Vars: $accounts, $input, $errors */
$canEdit = can('fin_accounts.edit');
$err = static fn(string $k) => isset($errors[$k]) ? '<div class="invalid-feedback d-block">' . e($errors[$k]) . '</div>' : '';
$val = static fn(string $k, string $d = '') => (string) ($input[$k] ?? $d);
$openForm = $val('_form');
$total = array_sum(array_map(static fn($a) => (float) $a['balance'], array_filter($accounts, static fn($a) => (int) $a['is_active'])));
$active = array_values(array_filter($accounts, static fn($a) => (int) $a['is_active']));
$icon = ['cash' => 'bi-cash-coin', 'bank' => 'bi-bank2', 'bkash' => 'bi-phone', 'nagad' => 'bi-phone', 'rocket' => 'bi-phone', 'other' => 'bi-wallet'];
$accSelect = static function (string $name, string $label, string $sel) use ($active, $err): string {
    $h = '<label class="form-label small mb-1">' . e($label) . ' *</label><select class="form-select form-select-sm" name="' . $name . '" required><option value="">' . e(__('select')) . '</option>';
    foreach ($active as $a) {
        $h .= '<option value="' . (int) $a['id'] . '"' . ($sel === (string) $a['id'] ? ' selected' : '') . '>' . e($a['name']) . ' (' . e(money($a['balance'])) . ')</option>';
    }
    return $h . '</select>' . $err($name);
};
$methodSelect = static function (string $sel): string {
    $h = '<label class="form-label small mb-1">' . e(__('rp_method')) . '</label><select class="form-select form-select-sm" name="payment_method">';
    foreach (FinLedger::METHODS as $m) {
        $h .= '<option value="' . $m . '"' . ($sel === $m ? ' selected' : '') . '>' . e(__('acc_pm_' . $m)) . '</option>';
    }
    return $h . '</select>';
};
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h4 mb-0"><i class="bi bi-safe"></i> <?= e(__('fin_cash_bank')) ?></h1>
        <div class="small text-muted"><?= e(__('fin_accounts_help')) ?></div>
    </div>
    <?php if ($canEdit): ?>
        <div class="d-flex flex-wrap gap-2">
            <button class="btn btn-brand btn-sm" data-bs-toggle="collapse" data-bs-target="#fAccount" aria-expanded="false"><i class="bi bi-plus-circle"></i> <?= e(__('fin_add_account')) ?></button>
            <button class="btn btn-outline-secondary btn-sm" data-bs-toggle="collapse" data-bs-target="#fTransfer"><i class="bi bi-arrow-left-right"></i> <?= e(__('fin_transfer')) ?></button>
            <button class="btn btn-outline-success btn-sm" data-bs-toggle="collapse" data-bs-target="#fReceipt"><i class="bi bi-box-arrow-in-down"></i> <?= e(__('fin_other_in')) ?></button>
            <button class="btn btn-outline-danger btn-sm" data-bs-toggle="collapse" data-bs-target="#fPayment"><i class="bi bi-box-arrow-up"></i> <?= e(__('fin_other_out')) ?></button>
        </div>
    <?php endif; ?>
</div>
<?= View::partial('admin/finance/_nav', ['active' => 'accounts']) ?>

<?php if ($canEdit): ?>
    <?php $editing = $openForm === 'account' ? (int) $val('id') : 0; ?>
    <form method="post" action="<?= e(url('admin/finance/accounts')) ?>" class="collapse card border-0 shadow-sm mb-3 <?= $openForm === 'account' ? 'show' : '' ?>" id="fAccount">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $editing ?: '' ?>" data-acc-id>
        <div class="card-header bg-white fw-semibold small" data-acc-title><?= e(__($editing ? 'fin_edit_account' : 'fin_add_account')) ?></div>
        <div class="card-body row g-2">
            <div class="col-md-4"><label class="form-label small mb-1"><?= e(__('name')) ?> *</label><input class="form-control form-control-sm" name="name" maxlength="100" value="<?= e($val('name')) ?>" required placeholder="<?= e(__('fin_account_name_ph')) ?>"><?= $err('name') ?></div>
            <div class="col-6 col-md-2"><label class="form-label small mb-1"><?= e(__('type')) ?></label>
                <select class="form-select form-select-sm" name="type"><?php foreach (FinLedger::ACCOUNT_TYPES as $t): ?><option value="<?= $t ?>" <?= $val('type') === $t ? 'selected' : '' ?>><?= e(__('fin_acct_' . $t)) ?></option><?php endforeach; ?></select></div>
            <div class="col-6 col-md-3"><label class="form-label small mb-1"><?= e(__('fin_account_no')) ?></label><input class="form-control form-control-sm" name="account_no" maxlength="50" value="<?= e($val('account_no')) ?>"></div>
            <div class="col-6 col-md-3"><label class="form-label small mb-1"><?= e(__('fin_bank_name')) ?></label><input class="form-control form-control-sm" name="bank_name" maxlength="100" value="<?= e($val('bank_name')) ?>"></div>
            <div class="col-6 col-md-3"><label class="form-label small mb-1"><?= e(__('fin_branch')) ?></label><input class="form-control form-control-sm" name="branch" maxlength="100" value="<?= e($val('branch')) ?>"></div>
            <div class="col-6 col-md-3"><label class="form-label small mb-1"><?= e(__('fin_opening_balance')) ?> (৳)</label><input class="form-control form-control-sm" name="opening_balance" inputmode="decimal" value="<?= e($val('opening_balance', '0')) ?>"><?= $err('opening_balance') ?></div>
            <div class="col-6 col-md-3"><label class="form-label small mb-1"><?= e(__('fin_opening_date')) ?></label><input class="form-control form-control-sm" type="date" name="opening_date" value="<?= e($val('opening_date', date('Y-m-d'))) ?>"><?= $err('opening_date') ?></div>
            <div class="col-md-3"><label class="form-label small mb-1"><?= e(__('notes')) ?></label><input class="form-control form-control-sm" name="note" maxlength="255" value="<?= e($val('note')) ?>"></div>
            <div class="col-12 form-check ms-2" data-acc-active <?= $editing ? '' : 'hidden' ?>><input class="form-check-input" type="checkbox" name="is_active" value="1" id="accActive" <?= $val('is_active', '1') ? 'checked' : '' ?>><label class="form-check-label small" for="accActive"><?= e(__('active')) ?></label></div>
            <div class="col-12 small text-muted"><i class="bi bi-info-circle"></i> <?= e(__('fin_opening_help')) ?></div>
        </div>
        <div class="card-footer bg-white"><button class="btn btn-brand btn-sm"><i class="bi bi-check2"></i> <?= e(__('save')) ?></button></div>
    </form>

    <?php foreach (['transfer' => ['fTransfer', 'bi-arrow-left-right', 'fin_transfer'], 'receipt' => ['fReceipt', 'bi-box-arrow-in-down', 'fin_other_in'], 'payment' => ['fPayment', 'bi-box-arrow-up', 'fin_other_out']] as $kind => [$fid, $ic, $label]): $mine = $openForm === $kind; ?>
        <form method="post" action="<?= e(url('admin/finance/transactions')) ?>" class="collapse card border-0 shadow-sm mb-3 <?= $mine ? 'show' : '' ?>" id="<?= $fid ?>">
            <?= csrf_field() ?><input type="hidden" name="kind" value="<?= $kind ?>">
            <div class="card-header bg-white fw-semibold small"><i class="bi <?= $ic ?>"></i> <?= e(__($label)) ?> <span class="text-muted fw-normal">— <?= e(__('fin_help_' . $kind)) ?></span></div>
            <div class="card-body row g-2">
                <?php if ($kind !== 'receipt'): ?><div class="col-md-4"><?= $accSelect('from_account_id', __('fin_from_account'), $mine ? $val('from_account_id') : '') ?></div><?php endif; ?>
                <?php if ($kind !== 'payment'): ?><div class="col-md-4"><?= $accSelect('to_account_id', __('fin_to_account'), $mine ? $val('to_account_id') : '') ?></div><?php endif; ?>
                <?php if ($kind !== 'transfer'): ?>
                    <div class="col-md-4"><label class="form-label small mb-1"><?= e(__('fin_purpose')) ?> *</label>
                        <select class="form-select form-select-sm" name="purpose"><?php foreach (FinLedger::PURPOSES as $pp): ?><option value="<?= $pp ?>" <?= $mine && $val('purpose') === $pp ? 'selected' : '' ?>><?= e(__('fin_pp_' . $pp)) ?></option><?php endforeach; ?></select><?= $mine ? $err('purpose') : '' ?></div>
                <?php endif; ?>
                <div class="col-6 col-md-2"><label class="form-label small mb-1"><?= e(__('amount')) ?> (৳) *</label><input class="form-control form-control-sm" name="amount" inputmode="decimal" value="<?= e($mine ? $val('amount') : '') ?>" required><?= $mine ? $err('amount') : '' ?></div>
                <div class="col-6 col-md-2"><label class="form-label small mb-1"><?= e(__('date')) ?> *</label><input class="form-control form-control-sm" type="date" name="txn_date" value="<?= e($mine ? $val('txn_date') : date('Y-m-d')) ?>" max="<?= date('Y-m-d') ?>"><?= $mine ? $err('txn_date') : '' ?></div>
                <div class="col-6 col-md-2"><?= $methodSelect($mine ? $val('payment_method', 'cash') : ($kind === 'transfer' ? 'bank' : 'cash')) ?></div>
                <div class="col-6 col-md-3"><label class="form-label small mb-1"><?= e(__('fin_txn_ref')) ?></label><input class="form-control form-control-sm" name="reference" maxlength="100" value="<?= e($mine ? $val('reference') : '') ?>"><?= $mine ? $err('reference') : '' ?></div>
                <div class="col-md-<?= $kind === 'transfer' ? '3' : '5' ?>"><label class="form-label small mb-1"><?= e(__('notes')) ?><?= $kind !== 'transfer' ? ' *' : '' ?></label><input class="form-control form-control-sm" name="notes" maxlength="500" value="<?= e($mine ? $val('notes') : '') ?>"><?= $mine ? $err('notes') : '' ?></div>
                <?php if ($mine && $val('ask_negative')): ?>
                    <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="allow_negative" value="1" id="neg<?= $kind ?>"><label class="form-check-label small text-danger" for="neg<?= $kind ?>"><?= e(__('fin_allow_negative')) ?></label></div></div>
                <?php endif; ?>
            </div>
            <div class="card-footer bg-white"><button class="btn btn-brand btn-sm" data-confirm="<?= e(__('fin_confirm_post')) ?>"><i class="bi bi-check2"></i> <?= e(__('fin_post')) ?></button></div>
        </form>
    <?php endforeach; ?>
<?php endif; ?>

<div class="row g-3 mb-3">
    <div class="col-6 col-md-3"><div class="card stat-card border-0 shadow-sm h-100"><div class="card-body"><div class="small text-muted"><?= e(__('fin_total_balance')) ?></div><div class="fs-5 fw-semibold"><?= e(money($total)) ?></div></div></div></div>
    <?php foreach (FinLedger::balancesByType() as $t => $b): if (!$b && !in_array($t, ['cash', 'bank'], true)) { continue; } ?>
        <div class="col-6 col-md-3"><div class="card stat-card border-0 shadow-sm h-100"><div class="card-body"><div class="small text-muted"><i class="bi <?= $icon[$t] ?>"></i> <?= e(__('fin_acct_' . $t)) ?></div><div class="fs-5 fw-semibold <?= $b < 0 ? 'text-danger' : '' ?>"><?= e(money($b)) ?></div></div></div></div>
    <?php endforeach; ?>
</div>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light"><tr><th><?= e(__('fin_account')) ?></th><th><?= e(__('type')) ?></th><th><?= e(__('fin_account_no')) ?></th><th class="text-end"><?= e(__('fin_opening_balance')) ?></th><th class="text-end"><?= e(__('fin_balance')) ?></th><th><?= e(__('status')) ?></th><th></th></tr></thead>
            <tbody>
            <?php if (!$accounts): ?><tr><td colspan="7" class="text-center text-muted py-4"><?= e(__('no_records')) ?></td></tr><?php endif; ?>
            <?php foreach ($accounts as $a): ?>
                <tr>
                    <td><a class="fw-semibold text-decoration-none" href="<?= e(url('admin/finance/accounts/' . (int) $a['id'])) ?>"><i class="bi <?= $icon[$a['type']] ?>"></i> <?= e($a['name']) ?></a><?php if ($a['note']): ?><div class="text-muted"><?= e($a['note']) ?></div><?php endif; ?></td>
                    <td><?= e(__('fin_acct_' . $a['type'])) ?></td>
                    <td><?= e(trim(($a['bank_name'] ?? '') . ' ' . ($a['account_no'] ?? '') . ($a['branch'] ? ' (' . $a['branch'] . ')' : ''))) ?: '—' ?></td>
                    <td class="text-end text-nowrap"><?= e(money($a['opening_balance'])) ?><div class="text-muted"><?= e(dt($a['opening_date'], 'd M Y')) ?></div></td>
                    <td class="text-end text-nowrap fw-semibold <?= (float) $a['balance'] < 0 ? 'text-danger' : '' ?>"><?= e(money($a['balance'])) ?></td>
                    <td><span class="badge text-bg-<?= (int) $a['is_active'] ? 'success' : 'secondary' ?>"><?= e(__((int) $a['is_active'] ? 'active' : 'inactive')) ?></span></td>
                    <td class="text-end text-nowrap">
                        <a class="btn btn-outline-secondary btn-sm py-0" href="<?= e(url('admin/finance/accounts/' . (int) $a['id'])) ?>" title="<?= e(__('fin_statement')) ?>"><i class="bi bi-list-columns-reverse"></i></a>
                        <?php if ($canEdit): ?>
                            <button type="button" class="btn btn-outline-primary btn-sm py-0" data-acc-edit="<?= e(json_encode(array_intersect_key($a, array_flip(['id', 'name', 'type', 'account_no', 'bank_name', 'branch', 'opening_balance', 'opening_date', 'note', 'is_active'])), JSON_UNESCAPED_UNICODE)) ?>" title="<?= e(__('edit')) ?>"><i class="bi bi-pencil"></i></button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<p class="small text-muted mt-2"><i class="bi bi-info-circle"></i> <?= e(__('fin_balance_formula')) ?></p>
<script>
document.querySelectorAll('[data-acc-edit]').forEach(function (b) {
    b.addEventListener('click', function () {
        var a = JSON.parse(b.getAttribute('data-acc-edit')), f = document.getElementById('fAccount');
        Object.keys(a).forEach(function (k) {
            var el = f.querySelector('[name="' + k + '"]');
            if (!el) return;
            if (el.type === 'checkbox') { el.checked = a[k] == 1; } else { el.value = a[k] === null ? '' : a[k]; }
        });
        f.querySelector('[data-acc-active]').hidden = false;
        f.querySelector('[data-acc-title]').textContent = <?= json_encode(__('fin_edit_account'), JSON_UNESCAPED_UNICODE) ?> + ': ' + a.name;
        bootstrap.Collapse.getOrCreateInstance(f).show();
        f.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
});
</script>
