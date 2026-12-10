<?php
/** Admin: add / edit a vendor (shop, owner login, pickup, licences & documents, payout, settings).
 *  Vars: $v (null = new), $input, $errors, $types, $docs, $divisions, $districts, $upazilas */
$isNew = $v === null;
$err = static fn(string $f) => isset($errors[$f]) ? '<div class="invalid-feedback d-block">' . e($errors[$f]) . '</div>' : '';
$cls = static fn(string $f, string $base = 'form-control') => $base . ' ' . $base . '-sm' . (isset($errors[$f]) ? ' is-invalid' : '');
$val = static fn(string $f) => (string) ($input[$f] ?? '');
$loc = static fn(array $r) => tr($r['name_bn'], $r['name_en']);
$field = static function (string $name, string $label, string $col = 'col-md-6', array $o = []) use ($err, $cls, $val): string {
    $id = 'vf_' . $name;
    return '<div class="' . $col . '"><label class="form-label small" for="' . $id . '">' . e($label) . (!empty($o['req']) ? ' <span class="text-danger">*</span>' : '') . '</label>'
        . '<input class="' . $cls($name) . '" id="' . $id . '" name="' . $name . '" type="' . ($o['type'] ?? 'text') . '" value="' . e($o['value'] ?? $val($name)) . '"'
        . (isset($o['max']) ? ' maxlength="' . (int) $o['max'] . '"' : '') . (!empty($o['auto']) ? ' autocomplete="' . e($o['auto']) . '"' : '') . (isset($o['ph']) ? ' placeholder="' . e($o['ph']) . '"' : '') . '>'
        . (isset($o['help']) ? '<div class="form-text">' . e($o['help']) . '</div>' : '') . $err($name) . '</div>';
};
$action = $isNew ? url('admin/vendors/create') : url('admin/vendors/' . (int) $v['id'] . '/edit');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0"><i class="bi bi-shop"></i> <?= e($isNew ? __('vendor_add') : __('vendor_edit') . ' · ' . $v['shop_name']) ?></h1>
    <a class="btn btn-outline-secondary btn-sm" href="<?= e($isNew ? url('admin/vendors') : url('admin/vendors/' . (int) $v['id'])) ?>"><i class="bi bi-arrow-left"></i> <?= e(__('back')) ?></a>
</div>

<form method="post" action="<?= e($action) ?>" enctype="multipart/form-data" novalidate>
    <?= csrf_field() ?>
    <div class="row g-3">
        <div class="col-lg-8">
            <!-- Shop -->
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold"><i class="bi bi-shop"></i> <?= e(__('vr_shop')) ?></div>
                <div class="card-body row g-2">
                    <div class="col-md-6">
                        <label class="form-label small" for="vf_type"><?= e(__('vendor_type')) ?> <span class="text-danger">*</span></label>
                        <select class="<?= $cls('vendor_type_id', 'form-select') ?>" id="vf_type" name="vendor_type_id">
                            <option value=""><?= e(__('select')) ?></option>
                            <?php foreach ($types as $t): ?>
                                <option value="<?= (int) $t['id'] ?>" <?= $val('vendor_type_id') === (string) $t['id'] ? 'selected' : '' ?>><?= e(VendorType::label($t)) ?><?= (int) $t['needs_drug_license'] ? ' · Rx' : '' ?><?= (int) $t['is_active'] ? '' : ' (' . e(__('inactive')) . ')' ?></option>
                            <?php endforeach; ?>
                        </select><?= $err('vendor_type_id') ?>
                    </div>
                    <div class="col-md-6"></div>
                    <?= $field('shop_name', __('shop_name') . ' (English)', 'col-md-6', ['req' => true, 'max' => 150]) ?>
                    <?= $field('shop_name_bn', __('shop_name') . ' (বাংলা)', 'col-md-6', ['max' => 150]) ?>
                    <div class="col-12">
                        <label class="form-label small" for="vf_desc"><?= e(__('description')) ?></label>
                        <textarea class="<?= $cls('description') ?>" id="vf_desc" name="description" rows="2" maxlength="1000"><?= e($val('description')) ?></textarea><?= $err('description') ?>
                    </div>
                </div>
            </div>

            <!-- Owner + login -->
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold"><i class="bi bi-person-badge"></i> <?= e(__('login_details')) ?></div>
                <div class="card-body row g-2">
                    <?= $field('contact_person', __('owner_name'), 'col-md-6', ['req' => true, 'max' => 150]) ?>
                    <?= $field('phone', __('phone'), 'col-md-6', ['req' => true, 'max' => 20, 'ph' => '01XXXXXXXXX', 'help' => __('vendor_phone_login_admin')]) ?>
                    <?= $field('email', __('email'), 'col-md-6', ['type' => 'email', 'max' => 191, 'help' => __('vendor_email_orders')]) ?>
                    <?= $field('password', __('password'), 'col-md-6', ['req' => $isNew, 'type' => 'password', 'value' => '', 'max' => 72, 'auto' => 'new-password', 'help' => $isNew ? __('password_min8') : __('password_leave_blank')]) ?>
                </div>
            </div>

            <!-- Pickup -->
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold"><i class="bi bi-geo-alt"></i> <?= e(__('vr_pickup')) ?></div>
                <div class="card-body">
                    <div class="row g-2" data-location-picker data-api="<?= e(url('api/locations')) ?>">
                        <div class="col-md-4">
                            <label class="form-label small" for="vf_dv"><?= e(__('division')) ?> <span class="text-danger">*</span></label>
                            <select class="<?= $cls('division_id', 'form-select') ?>" id="vf_dv" name="division_id" data-level="division">
                                <option value=""><?= e(__('select')) ?></option>
                                <?php foreach ($divisions as $d): ?><option value="<?= (int) $d['id'] ?>" <?= $val('division_id') === (string) $d['id'] ? 'selected' : '' ?>><?= e($loc($d)) ?></option><?php endforeach; ?>
                            </select><?= $err('division_id') ?>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small" for="vf_ds"><?= e(__('district')) ?> <span class="text-danger">*</span></label>
                            <select class="<?= $cls('district_id', 'form-select') ?>" id="vf_ds" name="district_id" data-level="district" <?= $districts ? '' : 'disabled' ?>>
                                <option value=""><?= e(__('select')) ?></option>
                                <?php foreach ($districts as $d): ?><option value="<?= (int) $d['id'] ?>" <?= $val('district_id') === (string) $d['id'] ? 'selected' : '' ?>><?= e($loc($d)) ?></option><?php endforeach; ?>
                            </select><?= $err('district_id') ?>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small" for="vf_up"><?= e(__('upazila')) ?></label>
                            <select class="<?= $cls('upazila_id', 'form-select') ?>" id="vf_up" name="upazila_id" data-level="upazila" <?= $upazilas ? '' : 'disabled' ?>>
                                <option value=""><?= e(__('select')) ?></option>
                                <?php foreach ($upazilas as $d): ?><option value="<?= (int) $d['id'] ?>" <?= $val('upazila_id') === (string) $d['id'] ? 'selected' : '' ?>><?= e($loc($d)) ?></option><?php endforeach; ?>
                            </select><?= $err('upazila_id') ?>
                        </div>
                        <?= $field('pickup_address', __('pickup_address'), 'col-md-8', ['req' => true, 'max' => 255]) ?>
                        <?= $field('pickup_phone', __('pickup_phone'), 'col-md-4', ['max' => 20]) ?>
                        <div class="col-md-8">
                            <label class="form-label small" for="vf_pat"><?= e(__('pickup_default_label')) ?></label>
                            <select class="form-select" id="vf_pat" name="pickup_at">
                                <option value="seller" <?= $val('pickup_at') !== 'main' ? 'selected' : '' ?>><?= e(__('pickup_opt_seller')) ?></option>
                                <option value="main" <?= $val('pickup_at') === 'main' ? 'selected' : '' ?>><?= e(__('pickup_opt_main')) ?></option>
                            </select>
                            <div class="form-text"><?= e(__('pickup_default_help')) ?></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Licences + documents -->
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold"><i class="bi bi-file-earmark-text"></i> <?= e(__('documents')) ?></div>
                <div class="card-body">
                    <div class="row g-2 mb-3">
                        <?= $field('trade_license_no', __('trade_license_no'), 'col-md-4', ['max' => 100]) ?>
                        <?= $field('drug_license_no', __('drug_license_no'), 'col-md-4', ['max' => 100, 'help' => __('vendor_drug_needed')]) ?>
                        <?= $field('drug_license_expiry', __('drug_license_expiry'), 'col-md-4', ['type' => 'date']) ?>
                        <?= $field('nid_no', __('nid_no'), 'col-md-4', ['max' => 17]) ?>
                        <?= $field('tin_no', __('tin_no'), 'col-md-4', ['max' => 50]) ?>
                        <?= $field('bin_no', __('bin_no'), 'col-md-4', ['max' => 50]) ?>
                    </div>
                    <div class="row g-2">
                        <?php foreach (VendorAccount::DOCS as $d): ?>
                            <div class="col-md-6">
                                <label class="form-label small" for="vf_<?= $d ?>"><?= e(__('doc_' . $d)) ?></label>
                                <?php if (isset($docs[$d])): ?>
                                    <div class="small mb-1"><a href="<?= e(url('admin/vendors/' . (int) $v['id'] . '/documents/' . $d)) ?>" target="_blank" rel="noopener"><i class="bi bi-file-earmark-check"></i> <?= e(__('current_file')) ?></a> <span class="text-muted">· <?= e(__('replace_file')) ?></span></div>
                                <?php endif; ?>
                                <input class="<?= $cls($d . '_file') ?>" type="file" id="vf_<?= $d ?>" name="<?= $d ?>_file" accept=".jpg,.jpeg,.png,.webp,.pdf"><?= $err($d . '_file') ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Payout -->
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold"><i class="bi bi-bank"></i> <?= e(__('vr_payout')) ?></div>
                <div class="card-body row g-2">
                    <?= $field('bank_name', __('bank_name'), 'col-md-4', ['max' => 100]) ?>
                    <?= $field('bank_branch', __('bank_branch'), 'col-md-4', ['max' => 100]) ?>
                    <?= $field('bank_routing_no', __('bank_routing'), 'col-md-4', ['max' => 20]) ?>
                    <?= $field('bank_account_name', __('bank_account_name'), 'col-md-6', ['max' => 150]) ?>
                    <?= $field('bank_account_no', __('bank_account_no'), 'col-md-6', ['max' => 50]) ?>
                    <div class="col-md-4">
                        <label class="form-label small" for="vf_mfs"><?= e(__('mobile_banking')) ?></label>
                        <select class="<?= $cls('mobile_banking_provider', 'form-select') ?>" id="vf_mfs" name="mobile_banking_provider">
                            <option value="">—</option>
                            <?php foreach (VendorAccount::MFS as $m): ?><option value="<?= $m ?>" <?= $val('mobile_banking_provider') === $m ? 'selected' : '' ?>><?= e(__('mfs_' . $m)) ?></option><?php endforeach; ?>
                        </select><?= $err('mobile_banking_provider') ?>
                    </div>
                    <?= $field('mobile_banking_no', __('mobile_banking_no'), 'col-md-8', ['max' => 20]) ?>
                </div>
            </div>
        </div>

        <!-- Settings -->
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm mb-3 position-sticky" style="top: 80px">
                <div class="card-header bg-white fw-semibold"><i class="bi bi-sliders"></i> <?= e(__('settings')) ?></div>
                <div class="card-body">
                    <?php if ($isNew): ?>
                        <label class="form-label small d-block"><?= e(__('status')) ?></label>
                        <?php foreach (['approved', 'pending'] as $s): ?>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="status" id="vf_st_<?= $s ?>" value="<?= $s ?>" <?= ($val('status') ?: 'approved') === $s ? 'checked' : '' ?>>
                                <label class="form-check-label small" for="vf_st_<?= $s ?>"><?= e(__('vs_' . $s)) ?></label>
                            </div>
                        <?php endforeach; ?>
                        <hr>
                    <?php else: ?>
                        <p class="small mb-2"><?= e(__('status')) ?>: <span class="badge text-bg-<?= VendorAccount::BADGES[$v['status']] ?>"><?= e(__('vs_' . $v['status'])) ?></span></p>
                        <p class="small text-muted"><?= e(__('vendor_status_on_page')) ?></p>
                        <hr>
                    <?php endif; ?>
                    <?php if (can('commissions.edit')): ?>
                        <?= $field('commission_rate', __('commission_rate') . ' (%)', 'mb-3', ['max' => 6, 'ph' => __('cscope_global') . ' (' . num(number_format(Commission::globalRate(), 2)) . '%)', 'help' => __('leave_blank_keep')]) ?>
                    <?php endif; ?>
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" role="switch" id="vf_feat" name="is_featured" value="1" <?= $val('is_featured') === '1' ? 'checked' : '' ?>>
                        <label class="form-check-label small" for="vf_feat"><?= e(__('featured')) ?></label>
                    </div>
                    <button class="btn btn-brand w-100"><i class="bi bi-check2"></i> <?= e($isNew ? __('vendor_add') : __('save')) ?></button>
                </div>
            </div>
        </div>
    </div>
</form>
