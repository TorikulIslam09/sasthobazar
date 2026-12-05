<?php
/** Product types list. Vars: $types, $counts (slug => products), $fields (type id => fields), $input, $errors */
$err = static fn(string $f) => isset($errors[$f]) ? '<div class="invalid-feedback d-block">' . e($errors[$f]) . '</div>' : '';
$cls = static fn(string $f) => 'form-control form-control-sm' . (isset($errors[$f]) ? ' is-invalid' : '');
$old = static fn(string $k, string $d = '') => (string) ($input[$k] ?? $d);
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h4 mb-0"><i class="bi bi-ui-checks"></i> <?= e(__('pt_title')) ?></h1>
        <div class="small text-muted"><?= e(__('pt_intro')) ?></div>
    </div>
    <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('admin/products')) ?>"><i class="bi bi-capsule"></i> <?= e(__('products')) ?></a>
</div>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small"><tr>
                        <th><?= e(__('pt_type')) ?></th><th class="text-center"><?= e(__('pt_fields')) ?></th><th class="text-center"><?= e(__('products')) ?></th><th><?= e(__('status')) ?></th><th></th>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($types as $t): ?>
                            <tr>
                                <td>
                                    <a class="fw-semibold text-decoration-none" href="<?= e(url('admin/product-types/' . (int) $t['id'])) ?>"><i class="bi <?= e($t['icon']) ?> text-brand"></i> <?= e(tr($t['name_bn'], $t['name_en'])) ?></a>
                                    <div class="small text-muted"><?= e($t['name_en']) ?> · <code><?= e($t['slug']) ?></code></div>
                                </td>
                                <td class="text-center"><?= e(num((int) ($fields[(int) $t['id']] ?? 0))) ?></td>
                                <td class="text-center">
                                    <?php $n = (int) ($counts[$t['slug']] ?? 0); ?>
                                    <?php if ($n): ?><a href="<?= e(url('admin/products?type=' . rawurlencode($t['slug']))) ?>"><?= e(num($n)) ?></a><?php else: ?><span class="text-muted">0</span><?php endif; ?>
                                </td>
                                <td><span class="badge <?= (int) $t['is_active'] ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= e(__((int) $t['is_active'] ? 'active' : 'inactive')) ?></span></td>
                                <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('admin/product-types/' . (int) $t['id'])) ?>"><i class="bi bi-sliders"></i> <?= e(__('pt_manage_fields')) ?></a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <?php if (can('product_types.edit')): ?>
            <form class="card border-0 shadow-sm" method="post" action="<?= e(url('admin/product-types')) ?>">
                <?= csrf_field() ?>
                <div class="card-header bg-white fw-semibold"><i class="bi bi-plus-lg"></i> <?= e(__('pt_add_type')) ?></div>
                <div class="card-body">
                    <label class="form-label small" for="t_name_en"><?= e(__('name_en')) ?> *</label>
                    <input class="<?= $cls('name_en') ?> mb-2" id="t_name_en" name="name_en" maxlength="100" required value="<?= e($old('name_en')) ?>" placeholder="Pet Care">
                    <?= $err('name_en') ?>
                    <label class="form-label small" for="t_name_bn"><?= e(__('name_bn')) ?></label>
                    <input class="<?= $cls('name_bn') ?> mb-2" id="t_name_bn" name="name_bn" maxlength="100" value="<?= e($old('name_bn')) ?>">
                    <label class="form-label small" for="t_slug"><?= e(__('pt_slug')) ?> *</label>
                    <input class="<?= $cls('slug') ?> font-monospace mb-1" id="t_slug" name="slug" maxlength="40" required pattern="[a-z][a-z0-9_]{1,39}" value="<?= e($old('slug')) ?>" placeholder="pet_care">
                    <?= $err('slug') ?>
                    <div class="form-text mb-2"><?= e(__('pt_slug_help')) ?></div>
                    <div class="row g-2">
                        <div class="col-7">
                            <label class="form-label small" for="t_icon"><?= e(__('icon')) ?></label>
                            <input class="<?= $cls('icon') ?>" id="t_icon" name="icon" maxlength="40" value="<?= e($old('icon', 'bi-box')) ?>" placeholder="bi-box">
                        </div>
                        <div class="col-5">
                            <label class="form-label small" for="t_sort"><?= e(__('sort_order')) ?></label>
                            <input class="<?= $cls('sort_order') ?>" type="number" min="0" id="t_sort" name="sort_order" value="<?= e($old('sort_order', '100')) ?>">
                        </div>
                    </div>
                </div>
                <div class="card-footer bg-white"><button class="btn btn-brand btn-sm w-100"><i class="bi bi-check2"></i> <?= e(__('save')) ?></button></div>
            </form>
        <?php endif; ?>
        <div class="alert alert-light border small mt-3 mb-0"><i class="bi bi-info-circle"></i> <?= e(__('pt_help_box')) ?></div>
    </div>
</div>
