<?php
/** Expense form. Vars: $e (null = new), $input, $errors, $categories, $accounts */
$err = static fn(string $k) => isset($errors[$k]) ? '<div class="invalid-feedback d-block">' . e($errors[$k]) . '</div>' : '';
$cls = static fn(string $k, string $b = 'form-control') => $b . (isset($errors[$k]) ? ' is-invalid' : '');
$val = static fn(string $k) => (string) ($input[$k] ?? '');
$action = $e ? url('admin/finance/expenses/' . (int) $e['id']) : url('admin/finance/expenses');
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h4 mb-0"><i class="bi bi-wallet2"></i> <?= e($title) ?><?= $e ? ' <small class="text-muted">' . e($e['entry_no']) . '</small>' : '' ?></h1>
    <a class="btn btn-outline-secondary btn-sm" href="<?= e(url($e ? 'admin/finance/expenses/' . (int) $e['id'] : 'admin/finance/expenses')) ?>"><i class="bi bi-arrow-left"></i> <?= e(__('back')) ?></a>
</div>
<?php if (isset($errors['_'])): ?><div class="alert alert-danger small"><?= e($errors['_']) ?></div><?php endif; ?>
<form method="post" action="<?= e($action) ?>" enctype="multipart/form-data" class="card border-0 shadow-sm" style="max-width: 900px" novalidate>
    <?= csrf_field() ?>
    <div class="card-body row g-3">
        <?php if ($e && $e['status'] === 'approved'): ?><div class="col-12"><div class="alert alert-info small mb-0"><i class="bi bi-info-circle"></i> <?= e(__('fin_edit_repost_note')) ?></div></div><?php endif; ?>
        <?php if ($e && $e['status'] === 'rejected'): ?><div class="col-12"><div class="alert alert-warning small mb-0"><i class="bi bi-x-circle"></i> <?= e(__('fin_rejected_resubmit', ['reason' => $e['reject_reason'] ?? ''])) ?></div></div><?php endif; ?>
        <div class="col-md-8">
            <label class="form-label" for="tt"><?= e(__('fin_exp_title')) ?> *</label>
            <input class="<?= $cls('title') ?>" id="tt" name="title" maxlength="150" value="<?= e($val('title')) ?>" required placeholder="<?= e(__('fin_exp_title_ph')) ?>">
            <?= $err('title') ?>
        </div>
        <div class="col-md-4">
            <label class="form-label" for="cat"><?= e(__('category')) ?> *</label>
            <select class="<?= $cls('category_id', 'form-select') ?>" id="cat" name="category_id" required>
                <option value=""><?= e(__('select')) ?></option>
                <?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>" <?= $val('category_id') === (string) $c['id'] ? 'selected' : '' ?>><?= e(tr($c['name_bn'], $c['name_en'])) ?><?= (int) $c['in_pnl'] ? '' : ' *' ?></option><?php endforeach; ?>
                <?php if ($e && !in_array((int) $e['category_id'], array_map('intval', array_column($categories, 'id')), true)): ?><option value="<?= (int) $e['category_id'] ?>" selected><?= e(tr($e['name_bn'], $e['name_en'])) ?></option><?php endif; ?>
            </select>
            <?= $err('category_id') ?>
            <div class="form-text">* <?= e(__('fin_note_product_purchase')) ?></div>
        </div>
        <div class="col-6 col-md-3">
            <label class="form-label" for="amt"><?= e(__('amount')) ?> (৳) *</label>
            <input class="<?= $cls('amount') ?>" id="amt" name="amount" inputmode="decimal" value="<?= e($val('amount')) ?>" required>
            <?= $err('amount') ?>
        </div>
        <div class="col-6 col-md-3">
            <label class="form-label" for="dt"><?= e(__('fin_exp_date')) ?> *</label>
            <input class="<?= $cls('entry_date') ?>" type="date" id="dt" name="entry_date" value="<?= e($val('entry_date')) ?>" max="<?= date('Y-m-d') ?>" required>
            <?= $err('entry_date') ?>
        </div>
        <div class="col-6 col-md-3">
            <label class="form-label" for="pm"><?= e(__('fin_payment_method')) ?> *</label>
            <select class="<?= $cls('payment_method', 'form-select') ?>" id="pm" name="payment_method">
                <?php foreach (FinLedger::METHODS as $m): ?><option value="<?= $m ?>" <?= $val('payment_method') === $m ? 'selected' : '' ?>><?= e(__('acc_pm_' . $m)) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-md-3">
            <label class="form-label" for="acc"><?= e(__('fin_paid_from')) ?> *</label>
            <select class="<?= $cls('account_id', 'form-select') ?>" id="acc" name="account_id" required>
                <option value=""><?= e(__('select')) ?></option>
                <?php foreach ($accounts as $a): ?><option value="<?= (int) $a['id'] ?>" <?= $val('account_id') === (string) $a['id'] ? 'selected' : '' ?>><?= e($a['name']) ?> (<?= e(money($a['balance'])) ?>)</option><?php endforeach; ?>
            </select>
            <?= $err('account_id') ?>
        </div>
        <div class="col-md-6">
            <label class="form-label" for="pt"><?= e(__('fin_paid_to')) ?></label>
            <input class="<?= $cls('paid_to') ?>" id="pt" name="paid_to" maxlength="150" value="<?= e($val('paid_to')) ?>" placeholder="<?= e(__('fin_paid_to_ph')) ?>">
        </div>
        <div class="col-md-6">
            <label class="form-label" for="ref"><?= e(__('fin_txn_ref')) ?></label>
            <input class="<?= $cls('reference') ?>" id="ref" name="reference" maxlength="100" value="<?= e($val('reference')) ?>" placeholder="<?= e(__('acc_reference_ph')) ?>">
            <?= $err('reference') ?>
        </div>
        <div class="col-12">
            <label class="form-label" for="desc"><?= e(__('description')) ?></label>
            <textarea class="<?= $cls('description') ?>" id="desc" name="description" rows="2" maxlength="500"><?= e($val('description')) ?></textarea>
        </div>
        <div class="col-md-7">
            <label class="form-label" for="nt"><?= e(__('notes')) ?></label>
            <textarea class="form-control" id="nt" name="notes" rows="2" maxlength="2000"><?= e($val('notes')) ?></textarea>
        </div>
        <div class="col-md-5">
            <label class="form-label" for="rc"><?= e(__('fin_receipt_invoice')) ?></label>
            <input class="form-control" type="file" id="rc" name="receipt" accept="image/jpeg,image/png,image/webp,application/pdf">
            <div class="form-text"><?= e(__('fin_receipt_help')) ?></div>
            <?php if ($e && $e['receipt_path']): ?>
                <div class="small mt-1"><a href="<?= e(url('admin/finance/expenses/' . (int) $e['id'] . '/receipt')) ?>" target="_blank" rel="noopener"><i class="bi bi-paperclip"></i> <?= e($e['receipt_name'] ?: __('fin_receipt')) ?></a>
                    <label class="ms-2"><input type="checkbox" name="remove_receipt" value="1"> <?= e(__('remove')) ?></label></div>
            <?php endif; ?>
        </div>
        <?php if (!$e && can('expenses.approve')): ?>
            <div class="col-12"><div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" role="switch" name="approve_now" value="1" id="apn" <?= $val('approve_now') ? 'checked' : '' ?>>
                <label class="form-check-label" for="apn"><?= e(__('fin_approve_now')) ?></label>
            </div></div>
        <?php elseif (!$e): ?>
            <div class="col-12 small text-muted"><i class="bi bi-hourglass-split"></i> <?= e(__('fin_goes_for_approval')) ?></div>
        <?php endif; ?>
    </div>
    <div class="card-footer bg-white d-flex flex-wrap gap-2">
        <button class="btn btn-brand"><i class="bi bi-check2"></i> <?= e(__('save')) ?></button>
        <?php if (!$e): ?><button class="btn btn-outline-primary" name="add_another" value="1"><?= e(__('acc_save_add_another')) ?></button><?php endif; ?>
        <a class="btn btn-outline-secondary" href="<?= e(url('admin/finance/expenses')) ?>"><?= e(__('cancel')) ?></a>
    </div>
</form>
