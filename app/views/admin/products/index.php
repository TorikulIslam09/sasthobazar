<?php
/** Product list. Vars: $products, $paginator, $filters, $categories, $brands, $vendors, $statusCounts, $trashCount, $types */
$inTrash = !empty($filters['trash']);
$statusBadge = [
    'draft' => 'bg-secondary-subtle text-secondary', 'pending' => 'bg-warning-subtle text-warning-emphasis',
    'active' => 'bg-success-subtle text-success', 'inactive' => 'bg-dark-subtle text-dark', 'rejected' => 'bg-danger-subtle text-danger',
];
$qs = static function (array $over) use ($filters): string {
    $q = array_filter(array_merge($filters, $over, ['page' => null]), static fn($v) => $v !== '' && $v !== 0 && $v !== null);
    unset($q['per_page'], $q['trash']);
    if (!empty(array_merge($filters, $over)['trash'])) $q['view'] = 'trash';
    if (($filters['per_page'] ?? 20) !== 20) $q['per_page'] = $filters['per_page'];
    return $q ? '?' . http_build_query($q) : '';
};
$exportQs = http_build_query(array_filter(array_diff_key($filters, ['per_page' => 1, 'sort' => 1, 'trash' => 1])));
$activeFilters = count(array_filter(array_diff_key($filters, ['q' => 1, 'sort' => 1, 'per_page' => 1, 'status' => 1, 'trash' => 1])));
$allCount = array_sum($statusCounts);
// bulk actions this user may run (Admin → Products, ticked rows)
$bulkActs = array_keys(array_filter(AdminProductController::BULK, static fn($perm) => can($perm)));
$bulkActs = array_values($inTrash ? array_intersect($bulkActs, AdminProductController::TRASH_ACTIONS) : array_diff($bulkActs, ['restore', 'delete']));
$bulkGroups = [
    'bulk_grp_status' => ['active', 'pending', 'draft', 'inactive'],
    'bulk_grp_flags'  => ['feature', 'unfeature', 'cod_on', 'cod_off', 'rx_on', 'rx_off'],
    'bulk_grp_set'    => ['set_category', 'set_brand', 'set_type'],
    'bulk_grp_remove' => ['trash', 'restore', 'delete'],
];
$canBulk = $bulkActs && $products;
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0"><i class="bi bi-capsule"></i> <?= e(__('products')) ?></h1>
    <div class="d-flex flex-wrap gap-2">
        <?php if (can('products.approve')): $paN = (int) Database::getInstance()->fetchColumn("SELECT COUNT(*) FROM products WHERE status = 'pending' AND vendor_id IS NOT NULL AND deleted_at IS NULL"); ?>
            <a class="btn btn-sm <?= $paN ? 'btn-warning' : 'btn-outline-secondary' ?>" href="<?= e(url('admin/products/approvals')) ?>"><i class="bi bi-patch-check"></i> <?= e(__('pa_title')) ?><?php if ($paN): ?> <span class="badge bg-dark"><?= e(num($paN)) ?></span><?php endif; ?></a>
        <?php endif; ?>
        <?php if (can('products.import')): ?>
            <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('admin/products/import')) ?>"><i class="bi bi-upload"></i> <?= e(__('import_csv')) ?></a>
        <?php endif; ?>
        <?php if (can('products.export')): ?>
            <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('admin/products/export') . ($exportQs ? '?' . $exportQs : '')) ?>"><i class="bi bi-download"></i> <?= e(__('export_csv')) ?></a>
            <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('admin/products/export-package') . ($exportQs ? '?' . $exportQs : '')) ?>" title="<?= e(__('xfer_export_help')) ?>"><i class="bi bi-file-earmark-zip"></i> <?= e(__('xfer_export')) ?></a>
        <?php endif; ?>
        <?php if (can('products.create')): ?>
            <a class="btn btn-brand btn-sm" href="<?= e(url('admin/products/create')) ?>"><i class="bi bi-plus-lg"></i> <?= e(__('add_product')) ?></a>
        <?php endif; ?>
    </div>
</div>

<!-- Status tabs -->
<ul class="nav nav-pills nav-pills-sm flex-nowrap overflow-auto mb-2 status-tabs">
    <li class="nav-item"><a class="nav-link <?= $filters['status'] === '' && !$inTrash ? 'active' : '' ?>" href="<?= e(url('admin/products') . $qs(['status' => '', 'trash' => 0])) ?>"><?= e(__('all')) ?> <span class="badge bg-light text-dark"><?= e(num($allCount)) ?></span></a></li>
    <?php foreach (Product::STATUSES as $s): ?>
        <li class="nav-item"><a class="nav-link <?= $filters['status'] === $s && !$inTrash ? 'active' : '' ?>" href="<?= e(url('admin/products') . $qs(['status' => $s, 'trash' => 0])) ?>"><?= e(__('status_' . $s)) ?> <span class="badge bg-light text-dark"><?= e(num($statusCounts[$s] ?? 0)) ?></span></a></li>
    <?php endforeach; ?>
    <?php if (can('products.delete')): ?>
        <li class="nav-item ms-auto"><a class="nav-link <?= $inTrash ? 'active bg-danger' : 'text-danger' ?>" href="<?= e(url('admin/products') . $qs(['status' => '', 'trash' => 1])) ?>"><i class="bi bi-trash3"></i> <?= e(__('trash')) ?> <span class="badge bg-light text-dark"><?= e(num($trashCount)) ?></span></a></li>
    <?php endif; ?>
</ul>
<?php if ($inTrash): ?>
    <div class="alert alert-warning small py-2"><i class="bi bi-info-circle"></i> <?= e(__('trash_help')) ?></div>
<?php endif; ?>

<form class="card border-0 shadow-sm mb-3" method="get">
    <?php if ($filters['status'] !== ''): ?><input type="hidden" name="status" value="<?= e($filters['status']) ?>"><?php endif; ?>
    <?php if ($inTrash): ?><input type="hidden" name="view" value="trash"><?php endif; ?>
    <div class="card-body row g-2 align-items-end">
        <div class="col-12 col-lg-4">
            <div class="input-group input-group-sm">
                <span class="input-group-text"><i class="bi bi-search"></i></span>
                <input class="form-control" name="q" value="<?= e($filters['q']) ?>" placeholder="<?= e(__('search_product')) ?>" autofocus>
            </div>
        </div>
        <div class="col-6 col-md-4 col-lg-3">
            <select class="form-select form-select-sm" name="category_id">
                <option value=""><?= e(__('category')) ?>: <?= e(__('all')) ?></option>
                <?php foreach ($categories as $c): ?>
                    <option value="<?= (int) $c['id'] ?>" <?= $filters['category_id'] === (int) $c['id'] ? 'selected' : '' ?>><?= str_repeat('&nbsp;&nbsp;', (int) $c['depth']) . e(Category::label($c)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-md-4 col-lg-2">
            <select class="form-select form-select-sm" name="brand_id">
                <option value=""><?= e(__('brand')) ?>: <?= e(__('all')) ?></option>
                <?php foreach ($brands as $b): ?>
                    <option value="<?= (int) $b['id'] ?>" <?= $filters['brand_id'] === (int) $b['id'] ? 'selected' : '' ?>><?= e(Brand::label($b)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-12 col-md-4 col-lg-3 d-flex gap-1">
            <button class="btn btn-sm btn-brand flex-fill"><i class="bi bi-funnel"></i> <?= e(__('filter')) ?></button>
            <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#moreFilters" aria-expanded="<?= $activeFilters > 2 ? 'true' : 'false' ?>">
                <i class="bi bi-sliders"></i><?php if ($activeFilters): ?> <span class="badge bg-brand"><?= e(num($activeFilters)) ?></span><?php endif; ?>
            </button>
            <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('admin/products')) ?>" title="<?= e(__('reset')) ?>"><i class="bi bi-x-lg"></i></a>
        </div>

        <div class="collapse <?= ($filters['vendor'] || $filters['type'] || $filters['rx'] !== '' || $filters['cod'] !== '' || $filters['source'] !== '' || $filters['stock'] || $filters['sort'] !== 'newest' || $filters['per_page'] !== 20) ? 'show' : '' ?>" id="moreFilters">
            <div class="row g-2 pt-1">
                <div class="col-6 col-md-3 col-lg-2">
                    <select class="form-select form-select-sm" name="vendor">
                        <option value=""><?= e(__('seller')) ?>: <?= e(__('all')) ?></option>
                        <option value="inhouse" <?= $filters['vendor'] === 'inhouse' ? 'selected' : '' ?>><?= e(__('in_house')) ?></option>
                        <?php foreach ($vendors as $v): ?>
                            <option value="<?= (int) $v['id'] ?>" <?= $filters['vendor'] === (string) $v['id'] ? 'selected' : '' ?>><?= e(Vendor::label($v)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <select class="form-select form-select-sm" name="type">
                        <option value=""><?= e(__('type')) ?>: <?= e(__('all')) ?></option>
                        <?php foreach (ProductType::all() as $t => $ty): ?>
                            <option value="<?= e($t) ?>" <?= $filters['type'] === $t ? 'selected' : '' ?>><?= e(ProductType::label($t)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <select class="form-select form-select-sm" name="rx">
                        <option value="">Rx: <?= e(__('all')) ?></option>
                        <option value="1" <?= $filters['rx'] === '1' ? 'selected' : '' ?>><?= e(__('rx_required')) ?></option>
                        <option value="0" <?= $filters['rx'] === '0' ? 'selected' : '' ?>><?= e(__('rx_not_required')) ?></option>
                    </select>
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <select class="form-select form-select-sm" name="source">
                        <option value=""><?= e(__('src_title')) ?>: <?= e(__('all')) ?></option>
                        <?php foreach (Product::SOURCE_TYPES as $st): ?><option value="<?= e($st) ?>" <?= $filters['source'] === $st ? 'selected' : '' ?>><?= e(__('src_' . $st)) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <select class="form-select form-select-sm" name="cod">
                        <option value="">COD: <?= e(__('all')) ?></option>
                        <option value="1" <?= $filters['cod'] === '1' ? 'selected' : '' ?>><?= e(__('cod_filter_on')) ?></option>
                        <option value="0" <?= $filters['cod'] === '0' ? 'selected' : '' ?>><?= e(__('cod_filter_off')) ?></option>
                    </select>
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <select class="form-select form-select-sm" name="stock">
                        <option value=""><?= e(__('stock')) ?>: <?= e(__('all')) ?></option>
                        <option value="low" <?= $filters['stock'] === 'low' ? 'selected' : '' ?>><?= e(__('low_stock')) ?></option>
                        <option value="out" <?= $filters['stock'] === 'out' ? 'selected' : '' ?>><?= e(__('out_of_stock')) ?></option>
                    </select>
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <select class="form-select form-select-sm" name="photo">
                        <option value=""><?= e(__('pf_photo')) ?>: <?= e(__('all')) ?></option>
                        <option value="none" <?= ($filters['photo'] ?? '') === 'none' ? 'selected' : '' ?>><?= e(__('pf_photo_none')) ?></option>
                        <option value="has" <?= ($filters['photo'] ?? '') === 'has' ? 'selected' : '' ?>><?= e(__('pf_photo_has')) ?></option>
                    </select>
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <select class="form-select form-select-sm" name="sort">
                        <?php foreach (array_keys(Product::SORTS) as $s): ?>
                            <option value="<?= e($s) ?>" <?= $filters['sort'] === $s ? 'selected' : '' ?>><?= e(__('sort_' . $s)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <select class="form-select form-select-sm" name="per_page">
                        <?php foreach (AdminProductController::PER_PAGE as $n): ?>
                            <option value="<?= $n ?>" <?= $filters['per_page'] === $n ? 'selected' : '' ?>><?= e(__('per_page', ['n' => num($n)])) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>
    </div>
</form>

<?php if ($canBulk): ?>
<form id="bulkForm" method="post" action="<?= e(url('admin/products/bulk')) ?>" data-bulk
      data-confirm-delete="<?= e(__('bulk_confirm_delete')) ?>" data-confirm-other="<?= e(__('bulk_confirm_other')) ?>" data-need-action="<?= e(__('bulk_choose_action')) ?>" data-need-value="<?= e(__('bulk_pick_value')) ?>">
    <?= csrf_field() ?>
</form>
<?php endif; ?>
<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <?php if ($canBulk): ?><th class="bulk-col"><input class="form-check-input" type="checkbox" data-bulk-all aria-label="<?= e(__('bulk_select_page')) ?>" title="<?= e(__('bulk_select_page')) ?>"></th><?php endif; ?>
                    <th style="min-width:260px"><?= e(__('product')) ?></th>
                    <th class="d-none d-lg-table-cell"><?= e(__('category')) ?> / <?= e(__('brand')) ?></th>
                    <th class="text-end"><?= e(__('price')) ?></th>
                    <th class="text-center d-none d-md-table-cell"><?= e(__('stock')) ?></th>
                    <th><?= e(__('status')) ?></th>
                    <th class="text-end"><?= e(__('actions')) ?></th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$products): ?>
                <tr><td colspan="<?= $canBulk ? 7 : 6 ?>" class="text-center text-muted py-5">
                    <i class="bi bi-inbox fs-2 d-block mb-1"></i><?= e(__('no_records')) ?>
                    <?php if (can('products.create') && !$filters['q'] && !$activeFilters): ?>
                        <div class="mt-2"><a class="btn btn-sm btn-brand" href="<?= e(url('admin/products/create')) ?>"><i class="bi bi-plus-lg"></i> <?= e(__('add_product')) ?></a></div>
                    <?php endif; ?>
                </td></tr>
            <?php endif; ?>
            <?php foreach ($products as $p):
                $onSale = (float) $p['price'] < (float) $p['mrp'];
                $low = (int) $p['track_stock'] && (int) $p['stock_qty'] <= (int) $p['low_stock_threshold']; ?>
                <tr>
                    <?php if ($canBulk): ?><td class="bulk-col"><input class="form-check-input" type="checkbox" name="ids[]" value="<?= (int) $p['id'] ?>" form="bulkForm" data-bulk-item aria-label="<?= e(__('bulk_select_one', ['name' => Product::label($p)])) ?>"></td><?php endif; ?>
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <?php if ($p['image']): ?>
                                <img src="<?= e(url($p['image'])) ?>" alt="" class="rounded border thumb-md bg-white" loading="lazy">
                            <?php else: ?>
                                <span class="thumb-md d-inline-flex align-items-center justify-content-center rounded bg-light text-muted"><i class="bi bi-image"></i></span>
                            <?php endif; ?>
                            <div class="min-w-0">
                                <div class="fw-semibold text-truncate-2">
                                    <?php if (can('products.edit') && !$inTrash): ?>
                                        <a class="text-reset text-decoration-none" href="<?= e(url('admin/products/' . $p['id'] . '/edit')) ?>"><?= e(Product::label($p)) ?></a>
                                    <?php else: ?><?= e(Product::label($p)) ?><?php endif; ?>
                                    <?php if ((int) $p['requires_prescription']): ?><span class="badge bg-danger-subtle text-danger" title="<?= e(__('rx_required')) ?>">Rx</span><?php endif; ?>
                                    <?php if (($p['source_type'] ?? 'own') === 'external'): ?><span class="badge bg-info-subtle text-info-emphasis" title="<?= e(__('src_external') . ($p['source_name'] ? ': ' . $p['source_name'] : '') . ($p['source_ref'] ? ' · ' . $p['source_ref'] : '')) ?>"><i class="bi bi-box-arrow-in-down"></i> <?= e($p['source_name'] ?: __('src_external_short')) ?></span><?php endif; ?>
                                    <?php if (isset($p['cod_available']) && !(int) $p['cod_available']): ?><span class="badge bg-warning-subtle text-warning-emphasis" title="<?= e(__('cod_off_badge_title')) ?>"><?= e(__('cod_off_badge')) ?></span><?php endif; ?>
                                    <?php if ((int) $p['is_featured']): ?><i class="bi bi-star-fill text-warning small" title="<?= e(__('featured')) ?>"></i><?php endif; ?>
                                </div>
                                <div class="small text-muted">
                                    <span class="badge bg-light text-dark border fw-normal"><i class="bi <?= e(ProductType::get((string) $p['product_type'])['icon'] ?? 'bi-box') ?>"></i> <?= e(ProductType::label($p['product_type'])) ?></span>
                                    <?= e(trim(($p['generic_name'] ?? '') . ' ' . ($p['strength'] ?? ''))) ?>
                                    <?php if ($p['sku']): ?> · <span class="font-monospace"><?= e($p['sku']) ?></span><?php endif; ?>
                                    <?php if ((int) $p['variants_count']): ?> · <span class="badge bg-light text-dark border"><?= e(__('n_variants', ['n' => num($p['variants_count'])])) ?></span><?php endif; ?>
                                </div>
                                <div class="small"><?php if ($p['vendor_id']): ?><a class="badge rounded-pill bg-primary-subtle text-primary-emphasis text-decoration-none fw-semibold" href="<?= e(url('admin/products') . $qs(['vendor' => (string) $p['vendor_id']])) ?>" title="<?= e(__('pa_filter_seller')) ?>"><i class="bi bi-shop"></i> <?= e(tr($p['vendor_name_bn'], $p['vendor_name'])) ?></a><?php else: ?><span class="text-muted"><i class="bi bi-house"></i> <?= e(__('in_house')) ?></span><?php endif; ?></div>
                            </div>
                        </div>
                    </td>
                    <td class="d-none d-lg-table-cell small">
                        <div><?= e($p['category_name_en'] ? tr($p['category_name_bn'], $p['category_name_en']) : '—') ?></div>
                        <div class="text-muted"><?= e($p['brand_name'] ? tr($p['brand_name_bn'], $p['brand_name']) : '—') ?></div>
                    </td>
                    <td class="text-end text-nowrap">
                        <div class="fw-semibold"><?= e(money($p['price'])) ?></div>
                        <?php if ($onSale): ?><div class="small text-muted text-decoration-line-through"><?= e(money($p['mrp'])) ?></div><?php endif; ?>
                    </td>
                    <td class="text-center d-none d-md-table-cell">
                        <?php if (!(int) $p['track_stock']): ?>
                            <span class="text-muted small">∞</span>
                        <?php else: ?>
                            <span class="badge <?= (int) $p['stock_qty'] <= 0 ? 'bg-danger' : ($low ? 'bg-warning text-dark' : 'bg-light text-dark border') ?>"><?= e(num($p['stock_qty'])) ?></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span class="badge <?= e($statusBadge[$p['status']] ?? 'bg-light') ?>"><?= e(__('status_' . $p['status'])) ?></span>
                        <?php if ($inTrash): ?>
                            <div class="small text-danger"><i class="bi bi-trash3"></i> <?= e(dt($p['deleted_at'] ?? null, 'd M Y')) ?></div>
                        <?php else: ?>
                            <div class="small text-muted d-none d-xl-block"><?= e(dt($p['updated_at'] ?? $p['created_at'], 'd M Y')) ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="text-end text-nowrap">
                        <?php if ($inTrash): ?>
                            <?php if (can('products.delete')): ?>
                                <form method="post" action="<?= e(url('admin/products/bulk')) ?>" class="d-inline">
                                    <?= csrf_field() ?><input type="hidden" name="ids[]" value="<?= (int) $p['id'] ?>">
                                    <button class="btn btn-sm btn-outline-success" name="action" value="restore" title="<?= e(__('bulk_act_restore')) ?>"><i class="bi bi-arrow-counterclockwise"></i></button>
                                </form>
                                <form method="post" action="<?= e(url('admin/products/bulk')) ?>" class="d-inline" data-confirm="<?= e(__('confirm_delete_product', ['name' => $p['name_en']])) ?>" data-confirm-danger="1">
                                    <?= csrf_field() ?><input type="hidden" name="ids[]" value="<?= (int) $p['id'] ?>">
                                    <button class="btn btn-sm btn-outline-danger" name="action" value="delete" title="<?= e(__('bulk_act_delete')) ?>"><i class="bi bi-x-octagon"></i></button>
                                </form>
                            <?php endif; ?>
                        <?php else: ?>
                            <?php if (!empty($p['slug'])): ?>
                                <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('product/' . $p['slug'])) ?>" target="_blank" rel="noopener" title="<?= e(__('prod_preview')) ?>" aria-label="<?= e(__('prod_preview')) ?>"><i class="bi bi-eye"></i></a>
                            <?php endif; ?>
                            <?php if (can('products.edit')): ?>
                                <a class="btn btn-sm btn-outline-primary" href="<?= e(url('admin/products/' . $p['id'] . '/edit')) ?>" title="<?= e(__('edit')) ?>"><i class="bi bi-pencil"></i></a>
                            <?php endif; ?>
                            <?php if (can('products.delete')): ?>
                                <form method="post" action="<?= e(url('admin/products/bulk')) ?>" class="d-inline" data-confirm="<?= e(__('confirm_trash_product', ['name' => $p['name_en']])) ?>">
                                    <?= csrf_field() ?><input type="hidden" name="ids[]" value="<?= (int) $p['id'] ?>">
                                    <button class="btn btn-sm btn-outline-danger" name="action" value="trash" title="<?= e(__('bulk_act_trash')) ?>"><i class="bi bi-trash"></i></button>
                                </form>
                            <?php endif; ?>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="card-footer bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
        <?php $links = $paginator->links(); ?>
        <?php if ($links === ''): ?><span class="small text-muted"><?= e(__('showing', ['from' => num($paginator->from()), 'to' => num($paginator->to()), 'total' => num($paginator->total)])) ?></span><?php endif; ?>
        <?= $links ?>
    </div>
</div>

<?php if ($canBulk): ?>
<!-- Bulk bar: appears when at least one product is ticked -->
<div class="bulk-bar" data-bulk-bar hidden role="region" aria-label="<?= e(__('bulk_actions')) ?>">
    <span class="bulk-count"><i class="bi bi-check2-square"></i> <span data-bulk-count-text data-tpl="<?= e(__('bulk_n_selected', ['n' => '{n}'])) ?>"></span></span>
    <select class="form-select form-select-sm" name="action" form="bulkForm" aria-label="<?= e(__('bulk_actions')) ?>">
        <option value=""><?= e(__('bulk_actions')) ?>…</option>
        <?php foreach ($bulkGroups as $grp => $acts): $acts = array_values(array_intersect($acts, $bulkActs)); if (!$acts) { continue; } ?>
            <optgroup label="<?= e(__($grp)) ?>">
                <?php foreach ($acts as $a): ?>
                    <option value="<?= e($a) ?>"><?= e(__('bulk_act_' . $a)) ?></option>
                <?php endforeach; ?>
            </optgroup>
        <?php endforeach; ?>
    </select>
    <?php if (in_array('set_category', $bulkActs, true)): ?>
        <select class="form-select form-select-sm" name="bulk_category_id" form="bulkForm" data-bulk-value="set_category" hidden aria-label="<?= e(__('category')) ?>">
            <option value=""><?= e(__('category')) ?>…</option>
            <?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>"><?= str_repeat('&nbsp;&nbsp;', (int) $c['depth']) . e(Category::label($c)) ?></option><?php endforeach; ?>
        </select>
        <select class="form-select form-select-sm" name="bulk_brand_id" form="bulkForm" data-bulk-value="set_brand" hidden aria-label="<?= e(__('brand')) ?>">
            <option value=""><?= e(__('brand')) ?>…</option>
            <option value="0">— <?= e(__('bulk_no_brand')) ?> —</option>
            <?php foreach ($brands as $b): ?><option value="<?= (int) $b['id'] ?>"><?= e(Brand::label($b)) ?></option><?php endforeach; ?>
        </select>
        <select class="form-select form-select-sm" name="bulk_type" form="bulkForm" data-bulk-value="set_type" hidden aria-label="<?= e(__('pt_type')) ?>">
            <option value=""><?= e(__('pt_type')) ?>…</option>
            <?php foreach ($types as $t): ?><option value="<?= e($t['slug']) ?>"><?= e(ProductType::label($t['slug'])) ?></option><?php endforeach; ?>
        </select>
    <?php endif; ?>
    <button type="submit" class="btn btn-sm btn-brand" form="bulkForm"><?= e(__('apply')) ?></button>
    <?php if ($inTrash && in_array('restore', $bulkActs, true)): ?>
        <button type="submit" class="btn btn-sm btn-success" form="bulkForm" name="action" value="restore"><i class="bi bi-arrow-counterclockwise"></i><span class="d-none d-sm-inline"> <?= e(__('bulk_act_restore')) ?></span></button>
    <?php endif; ?>
    <?php if ($inTrash && in_array('delete', $bulkActs, true)): ?>
        <button type="submit" class="btn btn-sm btn-danger" form="bulkForm" name="action" value="delete" data-bulk-delete><i class="bi bi-x-octagon"></i><span class="d-none d-sm-inline"> <?= e(__('bulk_act_delete')) ?></span></button>
    <?php elseif (!$inTrash && in_array('trash', $bulkActs, true)): ?>
        <button type="submit" class="btn btn-sm btn-danger" form="bulkForm" name="action" value="trash"><i class="bi bi-trash"></i><span class="d-none d-sm-inline"> <?= e(__('bulk_act_trash')) ?></span></button>
    <?php endif; ?>
    <button type="button" class="btn btn-sm btn-link text-white-50 ms-auto px-1" data-bulk-clear title="<?= e(__('bulk_clear')) ?>" aria-label="<?= e(__('bulk_clear')) ?>"><i class="bi bi-x-lg"></i></button>
</div>
<?php endif; ?>
