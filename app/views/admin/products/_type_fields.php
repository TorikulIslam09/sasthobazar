<?php
/**
 * The fields of the chosen product type (admin + seller product form).
 * The chosen type's fields are drawn in the form; every type also has a <template>, so changing the type swaps the
 * fields in the browser (values with the same name are carried over). Fields of other types are never posted.
 * Vars: $input (form values), $errors, $type (chosen slug or ''), $compact (bool, seller form), $canRx (may set the prescription flag)
 */
$compact ??= false;
$canRx ??= true;
$val = static fn(string $k) => (string) ($input[$k] ?? '');
$panel = static function (string $slug) use ($val, $errors, $compact, $canRx): string {
    $fields = array_values(array_filter(ProductType::fields($slug), static fn($f) => $canRx || $f['kind'] !== 'rx'));
    ob_start();
    if (!$fields): ?>
        <p class="text-muted small mb-0"><i class="bi bi-info-circle"></i> <?= e(__('pt_no_fields')) ?></p>
    <?php endif; ?>
    <div class="row g-3">
        <?php foreach ($fields as $f):
            $name = ProductType::inputName($f);
            $post = $f['column_name'] ? $name : 'attr[' . $f['field_key'] . ']';
            $id = 'tf_' . $name;
            $label = ProductType::fieldLabel($f);
            $req = (int) $f['is_required'];
            $bad = isset($errors[$name]) ? ' is-invalid' : '';
            $wide = $f['kind'] === 'textarea' || $f['kind'] === 'rx';
            ?>
            <div class="<?= $wide ? 'col-12' : ($compact ? 'col-md-4 col-6' : 'col-md-6') ?>">
                <?php if ($f['kind'] === 'rx'): ?>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" id="requires_prescription" name="requires_prescription" value="1" <?= $val('requires_prescription') === '1' ? 'checked' : '' ?>>
                        <label class="form-check-label fw-semibold" for="requires_prescription"><i class="bi bi-file-medical text-danger"></i> <?= e($label) ?></label>
                    </div>
                    <div class="form-text d-none text-warning-emphasis" data-rx-hint><i class="bi bi-exclamation-triangle"></i> <?= e(__('rx_category_hint')) ?></div>
                    <?php if (isset($errors['requires_prescription'])): ?><div class="invalid-feedback d-block"><?= e($errors['requires_prescription']) ?></div><?php endif; ?>
                <?php else: ?>
                <label class="form-label" for="<?= e($id) ?>"><?= e($label) ?><?= $req ? ' <span class="text-danger">*</span>' : '' ?></label>
                <?php if ($f['kind'] === 'textarea'): ?>
                    <textarea class="form-control<?= $bad ?>" id="<?= e($id) ?>" name="<?= e($post) ?>" rows="3" maxlength="<?= ProductType::MAX_LONG ?>" placeholder="<?= e((string) $f['placeholder']) ?>"><?= e($val($name)) ?></textarea>
                <?php elseif ($f['kind'] === 'select'): $opts = ProductType::choices($f); $cur = $val($name); ?>
                    <input class="form-control<?= $bad ?>" id="<?= e($id) ?>" name="<?= e($post) ?>" maxlength="255" value="<?= e($cur) ?>" list="<?= e($id) ?>_list" placeholder="<?= e((string) ($f['placeholder'] ?: __('pt_choose_or_type'))) ?>">
                    <datalist id="<?= e($id) ?>_list"><?php foreach ($opts as $o): ?><option value="<?= e($o) ?>"><?php endforeach; ?></datalist>
                <?php else: ?>
                    <input class="form-control<?= $bad ?>" id="<?= e($id) ?>" name="<?= e($post) ?>"
                           type="<?= $f['kind'] === 'date' ? 'date' : 'text' ?>" <?= $f['kind'] === 'number' ? 'inputmode="decimal"' : '' ?>
                           maxlength="<?= (int) (($f['column_name'] && is_int(ProductType::COLUMNS[$f['column_name']] ?? null) && ProductType::COLUMNS[$f['column_name']] > 0) ? ProductType::COLUMNS[$f['column_name']] : ProductType::MAX_TEXT) ?>"
                           value="<?= e($val($name)) ?>" placeholder="<?= e((string) $f['placeholder']) ?>">
                <?php endif; ?>
                <?php if (isset($errors[$name])): ?><div class="invalid-feedback"><?= e($errors[$name]) ?></div><?php endif; ?>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
    <?php return (string) ob_get_clean();
};
?>
<div data-type-fields>
    <div data-type-empty class="text-muted small <?= $type !== '' ? 'd-none' : '' ?>"><i class="bi bi-arrow-up-circle"></i> <?= e(__('pt_choose_first')) ?></div>
    <div data-type-active data-type="<?= e($type) ?>"><?= $type !== '' ? $panel($type) : '' ?></div>
    <?php foreach (ProductType::options($type) as $slug => $t): ?>
        <template data-type-tpl="<?= e($slug) ?>"><?= $panel($slug) ?></template>
    <?php endforeach; ?>
</div>
