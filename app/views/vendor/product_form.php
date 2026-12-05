<?php
/** Seller's add / edit product form. Vars: $vendor, $product (null = new), $input, $errors, $images, $hasSizes, $categories, $brands, $canRx */
$err = static fn(string $f) => isset($errors[$f]) ? '<div class="invalid-feedback d-block">' . e($errors[$f]) . '</div>' : '';
$cls = static fn(string $f, string $base = 'form-control') => $base . (isset($errors[$f]) ? ' is-invalid' : '');
$val = static fn(string $f) => (string) ($input[$f] ?? '');
$action = $product ? url('vendor-panel/products/' . (int) $product['id']) : url('vendor-panel/products');
$live = $product && $product['status'] === 'active';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h4 mb-0"><i class="bi bi-capsule"></i> <?= e($title) ?></h1>
    <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('vendor-panel/products')) ?>"><i class="bi bi-arrow-left"></i> <?= e(__('back')) ?></a>
</div>

<?php if ($product && $product['status'] === 'rejected'): ?>
    <div class="alert alert-danger small"><i class="bi bi-x-circle"></i> <?= e(__('vp_was_rejected')) ?><?= $product['rejection_reason'] ? ': <b>' . e($product['rejection_reason']) . '</b>' : '' ?></div>
<?php elseif ($product && $product['status'] === 'pending'): ?>
    <div class="alert alert-warning small"><i class="bi bi-hourglass-split"></i> <?= e(__('vp_waiting_long')) ?></div>
<?php elseif ($live): ?>
    <div class="alert alert-light border small"><i class="bi bi-info-circle"></i> <?= e(__('vp_live_note')) ?></div>
<?php else: ?>
    <div class="alert alert-light border small"><i class="bi bi-info-circle"></i> <?= e(__('vp_new_note')) ?></div>
<?php endif; ?>
<?php if ($errors): ?><div class="alert alert-danger small py-2"><i class="bi bi-exclamation-triangle"></i> <?= e(__('form_has_errors')) ?></div><?php endif; ?>

<form method="post" action="<?= e($action) ?>" enctype="multipart/form-data" novalidate>
    <?= csrf_field() ?>
    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold"><i class="bi bi-card-text"></i> <?= e(__('vp_basic')) ?></div>
                <div class="card-body row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="name_en"><?= e(__('name_en')) ?> *</label>
                        <input class="<?= $cls('name_en') ?>" id="name_en" name="name_en" value="<?= e($val('name_en')) ?>" maxlength="255" required placeholder="Napa Extra">
                        <?= $err('name_en') ?>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="name_bn"><?= e(__('name_bn')) ?></label>
                        <input class="<?= $cls('name_bn') ?>" id="name_bn" name="name_bn" value="<?= e($val('name_bn')) ?>" maxlength="255" lang="bn" placeholder="নাপা এক্সট্রা">
                        <?= $err('name_bn') ?>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold" for="product_type"><?= e(__('product_type')) ?> *</label>
                        <select class="<?= $cls('product_type', 'form-select') ?>" id="product_type" name="product_type" required data-product-type>
                            <option value=""><?= e(__('pt_select_type')) ?></option>
                            <?php foreach (ProductType::options($val('product_type')) as $t => $ty): ?><option value="<?= e($t) ?>" <?= $val('product_type') === $t ? 'selected' : '' ?>><?= e(ProductType::label($t)) ?></option><?php endforeach; ?>
                        </select>
                        <?= $err('product_type') ?>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label" for="category_id"><?= e(__('category')) ?> *</label>
                        <select class="<?= $cls('category_id', 'form-select') ?>" id="category_id" name="category_id" required>
                            <option value=""><?= e(__('select')) ?></option>
                            <?php foreach ($categories as $c): ?>
                                <option value="<?= (int) $c['id'] ?>" <?= $val('category_id') === (string) $c['id'] ? 'selected' : '' ?>><?= e($c['path']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?= $err('category_id') ?>
                        <div class="form-text"><?= e(__('vc_missing')) ?> <a href="<?= e(url('vendor-panel/categories#request')) ?>" target="_blank"><?= e(__('vc_request_new')) ?> →</a></div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="brand_id"><?= e(__('brand_company')) ?></label>
                        <select class="<?= $cls('brand_id', 'form-select') ?>" id="brand_id" name="brand_id">
                            <option value="">—</option>
                            <?php foreach ($brands as $b): ?><option value="<?= (int) $b['id'] ?>" <?= $val('brand_id') === (string) $b['id'] ? 'selected' : '' ?>><?= e(tr($b['name_bn'] ?: $b['name'], $b['name'])) ?></option><?php endforeach; ?>
                        </select>
                        <?= $err('brand_id') ?>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="unit"><?= e(__('unit')) ?> *</label>
                        <select class="<?= $cls('unit', 'form-select') ?>" id="unit" name="unit">
                            <?php foreach (Product::UNITS as $u): ?><option value="<?= e($u) ?>" <?= $val('unit') === $u ? 'selected' : '' ?>><?= e($u) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="sku">SKU <span class="text-muted small">(<?= e(__('optional')) ?>)</span></label>
                        <input class="<?= $cls('sku') ?> font-monospace" id="sku" name="sku" value="<?= e($val('sku')) ?>" maxlength="100">
                        <?= $err('sku') ?>
                    </div>
                    <div class="col-md-6 d-flex align-items-end">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="cod_available" value="1" id="cod_available" <?= $val('cod_available') === '1' ? 'checked' : '' ?>>
                            <label class="form-check-label" for="cod_available" title="<?= e(__('cod_available_help')) ?>"><i class="bi bi-cash-coin text-success"></i> <?= e(__('cod_available')) ?></label>
                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="short_description"><?= e(__('short_description')) ?></label>
                        <input class="<?= $cls('short_description') ?>" id="short_description" name="short_description" value="<?= e($val('short_description')) ?>" maxlength="500">
                        <?= $err('short_description') ?>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="description"><?= e(__('description')) ?></label>
                        <textarea class="<?= $cls('description') ?>" id="description" name="description" rows="5" maxlength="20000"><?= e($val('description')) ?></textarea>
                        <?= $err('description') ?>
                    </div>
                </div>
            </div>
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold"><i class="bi bi-ui-checks"></i> <?= e(__('pt_type_details')) ?></div>
                <div class="card-body">
                    <?= View::partial('admin/products/_type_fields', ['input' => $input, 'errors' => $errors, 'type' => $val('product_type'), 'compact' => true, 'canRx' => $canRx]) ?>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold"><i class="bi bi-tag"></i> <?= e(__('vp_price_stock')) ?></div>
                <div class="card-body row g-3">
                    <?php if ($hasSizes): ?>
                        <div class="col-12 small text-muted"><i class="bi bi-info-circle"></i> <?= e(__('vp_has_sizes')) ?></div>
                    <?php else: ?>
                    <div class="col-6">
                        <label class="form-label" for="price"><?= e(__('vp_mrp')) ?> (৳) *</label>
                        <input class="<?= $cls('price') ?> text-end" id="price" name="price" value="<?= e($val('price')) ?>" inputmode="decimal" required>
                        <?= $err('price') ?>
                    </div>
                    <div class="col-6">
                        <label class="form-label" for="sale_price"><?= e(__('sale_price')) ?> (৳)</label>
                        <input class="<?= $cls('sale_price') ?> text-end" id="sale_price" name="sale_price" value="<?= e($val('sale_price')) ?>" inputmode="decimal" placeholder="<?= e(__('optional')) ?>">
                        <?= $err('sale_price') ?>
                    </div>
                    <div class="col-6">
                        <label class="form-label" for="stock"><?= e(__('vp_stock_qty')) ?></label>
                        <input class="<?= $cls('stock') ?> text-end" id="stock" name="stock" value="<?= e($val('stock')) ?>" inputmode="numeric" placeholder="0">
                        <?= $err('stock') ?>
                    </div>
                    <div class="col-6">
                        <label class="form-label" for="expiry_date"><?= e(__('expiry_date')) ?></label>
                        <input class="<?= $cls('expiry_date') ?>" type="date" id="expiry_date" name="expiry_date" value="<?= e($val('expiry_date')) ?>">
                        <?= $err('expiry_date') ?>
                    </div>
                    <div class="col-12 form-text mt-0"><?= e(__('vp_stock_help')) ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold"><i class="bi bi-images"></i> <?= e(__('images')) ?> *</div>
                <div class="card-body">
                    <?php if ($images): ?>
                        <div class="d-flex flex-wrap gap-2 mb-2">
                            <?php foreach ($images as $img): ?>
                                <label class="position-relative border rounded p-1 text-center small" style="width:88px">
                                    <img src="<?= e(url($img['path'])) ?>" alt="" class="rounded" style="width:78px;height:78px;object-fit:cover">
                                    <span class="d-block mt-1"><input type="checkbox" class="form-check-input" name="delete_image[<?= (int) $img['id'] ?>]" value="1"> <?= e(__('delete')) ?></span>
                                    <?php if ((int) $img['is_primary']): ?><span class="badge bg-brand position-absolute top-0 start-0 m-1">★</span><?php endif; ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <input class="<?= $cls('new_images') ?>" type="file" name="new_images[]" accept="image/jpeg,image/png,image/webp" multiple>
                    <div class="form-text"><?= e(__('vp_photo_help', ['n' => Product::MAX_IMAGES])) ?></div>
                    <?= $err('new_images') ?>
                </div>
            </div>

            <button class="btn btn-brand w-100"><i class="bi bi-send-check"></i> <?= e(__($product ? 'vp_save' : 'vp_submit')) ?></button>
        </div>
    </div>
</form>
