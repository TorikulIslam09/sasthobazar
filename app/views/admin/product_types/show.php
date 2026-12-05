<?php
/** One product type and its fields. Vars: $t, $fields, $products (count), $input, $errors, $editId */
$canEdit = can('product_types.edit');
$base = 'admin/product-types/' . (int) $t['id'];
$kindIcon = ['text' => 'bi-input-cursor-text', 'textarea' => 'bi-text-paragraph', 'number' => 'bi-123', 'date' => 'bi-calendar-event', 'select' => 'bi-menu-down', 'rx' => 'bi-file-medical'];
$hasOld = $input !== [];
/** The add / edit field form. $f = field row or null (new). */
$fieldForm = static function (?array $f) use ($base, $input, $errors, $hasOld): string {
    $isNew = $f === null;
    // after a failed save the typed values come back for the form that was sent
    $useOld = $hasOld && isset($input['label_en']) && ($isNew ? !isset($input['_fid']) : (int) ($input['_fid'] ?? 0) === (int) $f['id']);
    $v = static fn(string $k, string $d = '') => $useOld ? (string) ($input[$k] ?? $d) : (string) ($f[$k] ?? $d);
    $e = static fn(string $k) => $useOld && isset($errors[$k]) ? '<div class="invalid-feedback d-block">' . e($errors[$k]) . '</div>' : '';
    $id = $isNew ? 'nf' : 'f' . (int) $f['id'];
    ob_start(); ?>
    <form method="post" action="<?= e(url($base . '/fields' . ($isNew ? '' : '/' . (int) $f['id']))) ?>" class="row g-2 align-items-end" data-field-form>
        <?= csrf_field() ?>
        <?php if (!$isNew): ?><input type="hidden" name="_fid" value="<?= (int) $f['id'] ?>"><?php endif; ?>
        <div class="col-md-3 col-6">
            <label class="form-label small mb-0" for="<?= $id ?>_len"><?= e(__('pt_label_en')) ?> *</label>
            <input class="form-control form-control-sm" id="<?= $id ?>_len" name="label_en" maxlength="100" required value="<?= e($v('label_en')) ?>"><?= $e('label_en') ?>
        </div>
        <div class="col-md-3 col-6">
            <label class="form-label small mb-0" for="<?= $id ?>_lbn"><?= e(__('pt_label_bn')) ?></label>
            <input class="form-control form-control-sm" id="<?= $id ?>_lbn" name="label_bn" maxlength="100" value="<?= e($v('label_bn')) ?>">
        </div>
        <div class="col-md-2 col-6">
            <label class="form-label small mb-0" for="<?= $id ?>_key"><?= e(__('pt_key')) ?> *</label>
            <input class="form-control form-control-sm font-monospace" id="<?= $id ?>_key" name="field_key" maxlength="50" pattern="[a-z][a-z0-9_]{1,49}" <?= $isNew ? 'required' : 'readonly' ?> value="<?= e($v('field_key')) ?>" placeholder="warranty"><?= $e('field_key') ?>
        </div>
        <div class="col-md-2 col-6">
            <label class="form-label small mb-0" for="<?= $id ?>_kind"><?= e(__('pt_kind')) ?> *</label>
            <select class="form-select form-select-sm" id="<?= $id ?>_kind" name="kind" data-kind>
                <?php foreach (ProductType::KINDS as $k): ?><option value="<?= e($k) ?>" <?= $v('kind', 'text') === $k ? 'selected' : '' ?>><?= e(__('pt_kind_' . $k)) ?></option><?php endforeach; ?>
            </select><?= $e('kind') ?>
        </div>
        <div class="col-md-2 col-12">
            <label class="form-label small mb-0" for="<?= $id ?>_col"><?= e(__('pt_column')) ?></label>
            <select class="form-select form-select-sm" id="<?= $id ?>_col" name="column_name">
                <option value=""><?= e(__('pt_column_none')) ?></option>
                <?php foreach (array_keys(ProductType::COLUMNS) as $c): ?><option value="<?= e($c) ?>" <?= $v('column_name') === $c ? 'selected' : '' ?>><?= e(__('pt_col_' . $c)) ?></option><?php endforeach; ?>
            </select><?= $e('column_name') ?>
        </div>
        <div class="col-md-6" data-options-box>
            <label class="form-label small mb-0" for="<?= $id ?>_opt"><?= e(__('pt_options')) ?></label>
            <textarea class="form-control form-control-sm" id="<?= $id ?>_opt" name="options" rows="2" maxlength="5000" placeholder="<?= e(__('pt_options_ph')) ?>"><?= e($v('options')) ?></textarea><?= $e('options') ?>
        </div>
        <div class="col-md-6">
            <label class="form-label small mb-0" for="<?= $id ?>_ph"><?= e(__('pt_placeholder')) ?></label>
            <input class="form-control form-control-sm" id="<?= $id ?>_ph" name="placeholder" maxlength="150" value="<?= e($v('placeholder')) ?>">
        </div>
        <div class="col-12 d-flex flex-wrap gap-3 align-items-center">
            <?php foreach (['is_required' => 'pt_required', 'show_on_page' => 'pt_show_on_page', 'is_active' => 'active'] as $cb => $lbl): ?>
                <div class="form-check form-switch mb-0">
                    <input class="form-check-input" type="checkbox" role="switch" id="<?= $id . '_' . $cb ?>" name="<?= $cb ?>" value="1" <?= $v($cb, $isNew && $cb !== 'is_required' ? '1' : '0') === '1' ? 'checked' : '' ?>>
                    <label class="form-check-label small" for="<?= $id . '_' . $cb ?>"><?= e(__($lbl)) ?></label>
                </div>
            <?php endforeach; ?>
            <button class="btn btn-brand btn-sm ms-auto"><i class="bi bi-check2"></i> <?= e(__($isNew ? 'pt_add_field' : 'save')) ?></button>
            <?php if (!$isNew): ?><a class="btn btn-outline-secondary btn-sm" href="<?= e(url($base)) ?>"><?= e(__('cancel')) ?></a><?php endif; ?>
        </div>
    </form>
    <?php return (string) ob_get_clean();
};
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0">
        <a href="<?= e(url('admin/product-types')) ?>" class="text-decoration-none text-muted"><i class="bi bi-arrow-left"></i></a>
        <i class="bi <?= e($t['icon']) ?>"></i> <?= e(tr($t['name_bn'], $t['name_en'])) ?>
        <?php if (!(int) $t['is_active']): ?><span class="badge text-bg-secondary fs-6"><?= e(__('inactive')) ?></span><?php endif; ?>
    </h1>
    <div class="small text-muted"><code><?= e($t['slug']) ?></code> · <?= e(__('pt_used_by', ['n' => num($products)])) ?></div>
</div>

<div class="row g-3">
    <div class="col-xl-8">
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold"><i class="bi bi-list-check"></i> <?= e(__('pt_fields')) ?> <span class="text-muted small fw-normal">— <?= e(__('pt_fields_help')) ?></span></div>
            <ul class="list-group list-group-flush">
                <?php if (!$fields): ?><li class="list-group-item text-muted small"><?= e(__('pt_no_fields')) ?></li><?php endif; ?>
                <?php foreach ($fields as $i => $f): ?>
                    <li class="list-group-item" id="field-<?= (int) $f['id'] ?>">
                        <?php if ($canEdit && $editId === (int) $f['id']): ?>
                            <?= $fieldForm($f) ?>
                        <?php else: ?>
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <i class="bi <?= e($kindIcon[$f['kind']] ?? 'bi-input-cursor') ?> text-muted"></i>
                                <div class="me-auto min-w-0">
                                    <span class="fw-semibold <?= (int) $f['is_active'] ? '' : 'text-decoration-line-through text-muted' ?>"><?= e(tr($f['label_bn'], $f['label_en'])) ?></span>
                                    <?php if ((int) $f['is_required']): ?><span class="text-danger">*</span><?php endif; ?>
                                    <div class="small text-muted">
                                        <code><?= e($f['field_key']) ?></code> · <?= e(__('pt_kind_' . $f['kind'])) ?>
                                        · <?= $f['column_name'] ? '<i class="bi bi-link-45deg"></i> ' . e(__('pt_col_' . $f['column_name'])) : e(__('pt_attribute')) ?>
                                        <?php if (!(int) $f['show_on_page']): ?> · <i class="bi bi-eye-slash"></i> <?= e(__('pt_admin_only')) ?><?php endif; ?>
                                        <?php if (!(int) $f['is_active']): ?> · <?= e(__('inactive')) ?><?php endif; ?>
                                    </div>
                                </div>
                                <?php if ($canEdit): ?>
                                    <form method="post" action="<?= e(url($base . '/fields/' . (int) $f['id'] . '/move')) ?>" class="d-inline">
                                        <?= csrf_field() ?>
                                        <button class="btn btn-sm btn-light" name="dir" value="up" <?= $i === 0 ? 'disabled' : '' ?> title="<?= e(__('move_up')) ?>" aria-label="<?= e(__('move_up')) ?>"><i class="bi bi-arrow-up"></i></button>
                                        <button class="btn btn-sm btn-light" name="dir" value="down" <?= $i === count($fields) - 1 ? 'disabled' : '' ?> title="<?= e(__('move_down')) ?>" aria-label="<?= e(__('move_down')) ?>"><i class="bi bi-arrow-down"></i></button>
                                    </form>
                                    <a class="btn btn-sm btn-outline-secondary" href="<?= e(url($base) . '?edit=' . (int) $f['id'] . '#field-' . (int) $f['id']) ?>"><i class="bi bi-pencil"></i></a>
                                    <form method="post" action="<?= e(url($base . '/fields/' . (int) $f['id'] . '/delete')) ?>" class="d-inline" data-confirm="<?= e(__('pt_field_delete_confirm', ['name' => $f['label_en']])) ?>">
                                        <?= csrf_field() ?><button class="btn btn-sm btn-outline-danger" title="<?= e(__('delete')) ?>" aria-label="<?= e(__('delete')) ?>"><i class="bi bi-trash"></i></button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>

        <?php if ($canEdit): ?>
            <div class="card border-0 shadow-sm mb-3" id="new-field">
                <div class="card-header bg-white fw-semibold"><i class="bi bi-plus-lg"></i> <?= e(__('pt_add_field')) ?></div>
                <div class="card-body"><?= $fieldForm(null) ?></div>
            </div>
        <?php endif; ?>
    </div>

    <div class="col-xl-4">
        <?php if ($canEdit): ?>
            <form class="card border-0 shadow-sm mb-3" method="post" action="<?= e(url($base)) ?>">
                <?= csrf_field() ?>
                <div class="card-header bg-white fw-semibold"><i class="bi bi-pencil-square"></i> <?= e(__('pt_type_settings')) ?></div>
                <div class="card-body">
                    <?php $tv = static fn(string $k) => (string) (isset($input['name_en']) && !isset($input['_fid']) && !isset($input['label_en']) ? ($input[$k] ?? '') : ($t[$k] ?? '')); ?>
                    <label class="form-label small" for="tn_en"><?= e(__('name_en')) ?> *</label>
                    <input class="form-control form-control-sm mb-2" id="tn_en" name="name_en" maxlength="100" required value="<?= e($tv('name_en')) ?>">
                    <label class="form-label small" for="tn_bn"><?= e(__('name_bn')) ?></label>
                    <input class="form-control form-control-sm mb-2" id="tn_bn" name="name_bn" maxlength="100" value="<?= e($tv('name_bn')) ?>">
                    <div class="row g-2 mb-2">
                        <div class="col-7">
                            <label class="form-label small" for="tn_icon"><?= e(__('icon')) ?></label>
                            <input class="form-control form-control-sm" id="tn_icon" name="icon" maxlength="40" value="<?= e($tv('icon')) ?>">
                        </div>
                        <div class="col-5">
                            <label class="form-label small" for="tn_sort"><?= e(__('sort_order')) ?></label>
                            <input class="form-control form-control-sm" type="number" min="0" id="tn_sort" name="sort_order" value="<?= e($tv('sort_order')) ?>">
                        </div>
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" id="tn_active" name="is_active" value="1" <?= (int) $t['is_active'] ? 'checked' : '' ?>>
                        <label class="form-check-label small" for="tn_active"><?= e(__('pt_type_active')) ?></label>
                    </div>
                </div>
                <div class="card-footer bg-white"><button class="btn btn-brand btn-sm w-100"><i class="bi bi-check2"></i> <?= e(__('save')) ?></button></div>
            </form>
            <?php if ($products === 0): ?>
                <form method="post" action="<?= e(url($base . '/delete')) ?>" data-confirm="<?= e(__('pt_type_delete_confirm')) ?>" data-confirm-danger="1">
                    <?= csrf_field() ?><button class="btn btn-outline-danger btn-sm w-100"><i class="bi bi-trash"></i> <?= e(__('pt_delete_type')) ?></button>
                </form>
            <?php else: ?>
                <div class="small text-muted"><i class="bi bi-lock"></i> <?= e(__('pt_type_in_use', ['n' => num($products)])) ?></div>
            <?php endif; ?>
        <?php endif; ?>
        <div class="alert alert-light border small mt-3 mb-0"><i class="bi bi-info-circle"></i> <?= e(__('pt_column_help')) ?></div>
    </div>
</div>
