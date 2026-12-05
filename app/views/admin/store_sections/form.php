<?php
/** Store section add / edit. Vars: $s (?array), $input, $categories (tree rows with depth), $brands, $errors */
$err = static fn(string $f) => isset($errors[$f]) ? '<div class="invalid-feedback d-block">' . e($errors[$f]) . '</div>' : '';
$cls = static fn(string $f, string $base = 'form-control') => $base . (isset($errors[$f]) ? ' is-invalid' : '');
$val = static fn(string $f) => (string) ($input[$f] ?? '');
$src = $val('source') ?: 'category';
$ref = (int) ($input['ref_id'] ?? 0);
?>
<div class="mb-3">
    <a href="<?= e(url('admin/store-sections')) ?>" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> <?= e(__('store_sections')) ?></a>
    <h1 class="h4 mb-0"><?= e($s ? StoreSection::title($s) : __('add_section')) ?></h1>
</div>
<form method="post" action="<?= e(url($s ? 'admin/store-sections/' . (int) $s['id'] : 'admin/store-sections')) ?>" novalidate>
    <?= csrf_field() ?>
    <div class="card border-0 shadow-sm" style="max-width:860px">
        <div class="card-body row g-3">
            <div class="col-md-6">
                <label class="form-label" for="te"><?= e(__('title')) ?> (English) *</label>
                <input class="<?= $cls('title_en') ?>" id="te" name="title_en" value="<?= e($val('title_en')) ?>" maxlength="150" required placeholder="OTC Medicine">
                <?= $err('title_en') ?>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="tb"><?= e(__('title')) ?> (বাংলা)</label>
                <input class="form-control" id="tb" name="title_bn" value="<?= e($val('title_bn')) ?>" maxlength="150">
            </div>
            <div class="col-md-6">
                <label class="form-label" for="src"><?= e(__('ss_source')) ?> *</label>
                <select class="form-select" id="src" name="source" data-ss-source>
                    <?php foreach (StoreSection::SOURCES as $o): ?><option value="<?= $o ?>" <?= $src === $o ? 'selected' : '' ?>><?= e(__('ss_src_' . $o)) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-6" data-ss-ref="category" <?= $src === 'category' ? '' : 'hidden' ?>>
                <label class="form-label" for="cat"><?= e(__('category')) ?> *</label>
                <select class="<?= $cls('ref', 'form-select') ?>" id="cat" name="category_id">
                    <option value="">—</option>
                    <?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>" <?= $src === 'category' && $ref === (int) $c['id'] ? 'selected' : '' ?>><?= str_repeat('— ', (int) $c['depth']) . e(Category::label($c)) ?></option><?php endforeach; ?>
                </select>
                <?= $src === 'category' ? $err('ref') : '' ?>
            </div>
            <div class="col-md-6" data-ss-ref="brand" <?= $src === 'brand' ? '' : 'hidden' ?>>
                <label class="form-label" for="br"><?= e(__('brand')) ?> *</label>
                <select class="<?= $cls('ref', 'form-select') ?>" id="br" name="brand_id">
                    <option value="">—</option>
                    <?php foreach ($brands as $b): ?><option value="<?= (int) $b['id'] ?>" <?= $src === 'brand' && $ref === (int) $b['id'] ? 'selected' : '' ?>><?= e(Brand::label($b)) ?></option><?php endforeach; ?>
                </select>
                <?= $src === 'brand' ? $err('ref') : '' ?>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="sl"><?= e(__('slug')) ?></label>
                <input class="<?= $cls('slug') ?> font-monospace" id="sl" name="slug" value="<?= e($val('slug')) ?>" maxlength="120" placeholder="otc-medicine">
                <div class="form-text"><?= e(__('ss_slug_hint')) ?></div>
                <?= $err('slug') ?>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="mx"><?= e(__('ss_max_items')) ?></label>
                <input class="form-control" id="mx" name="max_items" type="number" min="<?= StoreSection::MIN_ITEMS ?>" max="<?= StoreSection::MAX_ITEMS ?>" value="<?= e($val('max_items') ?: '10') ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="ic"><?= e(__('icon')) ?> <?php if ($val('icon')): ?><i class="bi <?= e($val('icon')) ?>"></i><?php endif; ?></label>
                <input class="<?= $cls('icon') ?> font-monospace" id="ic" name="icon" value="<?= e($val('icon')) ?>" maxlength="50" placeholder="bi-capsule">
                <?= $err('icon') ?>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="so"><?= e(__('sort_order')) ?></label>
                <input class="form-control" id="so" name="sort_order" value="<?= e($val('sort_order')) ?>" inputmode="numeric" maxlength="6">
            </div>
            <div class="col-12">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" role="switch" id="ia" name="is_active" value="1" <?= (int) ($input['is_active'] ?? 1) ? 'checked' : '' ?>>
                    <label class="form-check-label" for="ia"><?= e(__('active')) ?></label>
                </div>
            </div>
        </div>
        <div class="card-footer bg-white d-flex gap-2 justify-content-end">
            <a class="btn btn-outline-secondary" href="<?= e(url('admin/store-sections')) ?>"><?= e(__('cancel')) ?></a>
            <button class="btn btn-brand"><i class="bi bi-check2"></i> <?= e(__('save')) ?></button>
        </div>
    </div>
</form>
