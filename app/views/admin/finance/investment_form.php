<?php
/** Investment / withdrawal form. Vars: $iv (null = new), $input, $errors, $investors, $accounts */
$err = static fn(string $k) => isset($errors[$k]) ? '<div class="invalid-feedback d-block">' . e($errors[$k]) . '</div>' : '';
$cls = static fn(string $k, string $b = 'form-control') => $b . (isset($errors[$k]) ? ' is-invalid' : '');
$val = static fn(string $k) => (string) ($input[$k] ?? '');
$kind = $val('kind') === 'withdrawal' ? 'withdrawal' : 'investment';
$action = $iv ? url('admin/finance/investments/' . (int) $iv['id']) : url('admin/finance/investments');
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h4 mb-0"><i class="bi bi-<?= $kind === 'withdrawal' ? 'box-arrow-up' : 'piggy-bank' ?>"></i> <?= e($title) ?><?= $iv ? ' <small class="text-muted">' . e($iv['investment_no']) . '</small>' : '' ?></h1>
    <a class="btn btn-outline-secondary btn-sm" href="<?= e(url($iv ? 'admin/finance/investments/' . (int) $iv['id'] : 'admin/finance/investments')) ?>"><i class="bi bi-arrow-left"></i> <?= e(__('back')) ?></a>
</div>
<?php if (isset($errors['_'])): ?><div class="alert alert-danger small"><?= e($errors['_']) ?></div><?php endif; ?>
<?php if (!$investors): ?>
    <div class="alert alert-warning small"><?= e(__('fin_add_investor_first')) ?> <a href="<?= e(url('admin/finance/investors')) ?>"><?= e(__('fin_add_investor')) ?></a></div>
<?php endif; ?>
<form method="post" action="<?= e($action) ?>" enctype="multipart/form-data" class="card border-0 shadow-sm" style="max-width: 860px" novalidate>
    <?= csrf_field() ?><input type="hidden" name="kind" value="<?= $kind ?>">
    <div class="card-body row g-3">
        <?php if ($iv): ?><div class="col-12"><div class="alert alert-info small mb-0"><i class="bi bi-info-circle"></i> <?= e(__('fin_edit_repost_note')) ?></div></div><?php endif; ?>
        <div class="col-md-6">
            <label class="form-label" for="inv"><?= e(__('fin_investor')) ?> *</label>
            <select class="<?= $cls('investor_id', 'form-select') ?>" id="inv" name="investor_id" required>
                <option value=""><?= e(__('select')) ?></option>
                <?php foreach ($investors as $i): ?><option value="<?= (int) $i['id'] ?>" <?= $val('investor_id') === (string) $i['id'] ? 'selected' : '' ?>><?= e($i['name']) ?> · <?= e($i['phone']) ?><?= $kind === 'withdrawal' ? ' (' . e(__('fin_balance')) . ': ' . e(money($i['balance'])) . ')' : '' ?></option><?php endforeach; ?>
            </select>
            <?= $err('investor_id') ?>
            <?php if (can('investors.edit')): ?><div class="form-text"><a href="<?= e(url('admin/finance/investors')) ?>"><?= e(__('fin_add_investor')) ?></a></div><?php endif; ?>
        </div>
        <div class="col-6 col-md-3">
            <label class="form-label" for="amt"><?= e(__('amount')) ?> (৳) *</label>
            <input class="<?= $cls('amount') ?>" id="amt" name="amount" inputmode="decimal" value="<?= e($val('amount')) ?>" required>
            <?= $err('amount') ?>
        </div>
        <div class="col-6 col-md-3">
            <label class="form-label" for="dt"><?= e(__('date')) ?> *</label>
            <input class="<?= $cls('invest_date') ?>" type="date" id="dt" name="invest_date" value="<?= e($val('invest_date')) ?>" max="<?= date('Y-m-d') ?>" required>
            <?= $err('invest_date') ?>
        </div>
        <div class="col-6 col-md-3">
            <label class="form-label" for="pm"><?= e(__('fin_payment_method')) ?> *</label>
            <select class="<?= $cls('payment_method', 'form-select') ?>" id="pm" name="payment_method">
                <?php foreach (FinLedger::METHODS as $m): ?><option value="<?= $m ?>" <?= $val('payment_method') === $m ? 'selected' : '' ?>><?= e(__('acc_pm_' . $m)) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-md-4">
            <label class="form-label" for="acc"><?= e(__($kind === 'withdrawal' ? 'fin_paid_from' : 'fin_received_into')) ?> *</label>
            <select class="<?= $cls('account_id', 'form-select') ?>" id="acc" name="account_id" required>
                <option value=""><?= e(__('select')) ?></option>
                <?php foreach ($accounts as $a): ?><option value="<?= (int) $a['id'] ?>" <?= $val('account_id') === (string) $a['id'] ? 'selected' : '' ?>><?= e($a['name']) ?> (<?= e(money($a['balance'])) ?>)</option><?php endforeach; ?>
            </select>
            <?= $err('account_id') ?>
        </div>
        <div class="col-md-5">
            <label class="form-label" for="ref"><?= e(__('fin_txn_ref')) ?></label>
            <input class="<?= $cls('reference') ?>" id="ref" name="reference" maxlength="100" value="<?= e($val('reference')) ?>" placeholder="<?= e(__('acc_reference_ph')) ?>">
            <?= $err('reference') ?>
            <?php if (isset($errors['reference'])): ?><div class="form-check mt-1"><input class="form-check-input" type="checkbox" name="no_reference" value="1" id="noRef"><label class="form-check-label small" for="noRef"><?= e(__('fin_no_reference')) ?></label></div><?php endif; ?>
        </div>
        <div class="col-12">
            <label class="form-label" for="pur"><?= e(__('fin_purpose')) ?></label>
            <input class="<?= $cls('purpose') ?>" id="pur" name="purpose" maxlength="255" value="<?= e($val('purpose')) ?>" placeholder="<?= e(__('fin_purpose_ph')) ?>">
        </div>
        <div class="col-md-7">
            <label class="form-label" for="nt"><?= e(__('notes')) ?></label>
            <textarea class="form-control" id="nt" name="notes" rows="2" maxlength="2000"><?= e($val('notes')) ?></textarea>
        </div>
        <div class="col-md-5">
            <label class="form-label" for="rc"><?= e(__('fin_receipt')) ?></label>
            <input class="form-control" type="file" id="rc" name="receipt" accept="image/jpeg,image/png,image/webp,application/pdf">
            <div class="form-text"><?= e(__('fin_receipt_help')) ?></div>
            <?php if ($iv && $iv['receipt_path']): ?>
                <div class="small mt-1"><a href="<?= e(url('admin/finance/investments/' . (int) $iv['id'] . '/receipt')) ?>" target="_blank" rel="noopener"><i class="bi bi-paperclip"></i> <?= e($iv['receipt_name'] ?: __('fin_receipt')) ?></a>
                    <label class="ms-2"><input type="checkbox" name="remove_receipt" value="1"> <?= e(__('remove')) ?></label></div>
            <?php endif; ?>
        </div>
    </div>
    <div class="card-footer bg-white d-flex gap-2">
        <button class="btn btn-brand" <?= $investors ? '' : 'disabled' ?>><i class="bi bi-check2"></i> <?= e(__('save')) ?></button>
        <a class="btn btn-outline-secondary" href="<?= e(url('admin/finance/investments')) ?>"><?= e(__('cancel')) ?></a>
    </div>
</form>
