<?php /** Vendor's own products. Vars: $rows, $pager, $q, $stock, $canAdd */ ?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
    <h1 class="h4 mb-0"><i class="bi bi-capsule"></i> <?= e(__('my_products')) ?></h1>
    <?php if ($canAdd): ?><a class="btn btn-brand btn-sm" href="<?= e(url('vendor-panel/products/create')) ?>"><i class="bi bi-plus-lg"></i> <?= e(__('vp_add')) ?></a><?php endif; ?>
</div>
<p class="small text-muted"><?= e(__($canAdd ? 'vp_help' : 'v_products_help')) ?></p>
<form class="mb-3 d-flex flex-wrap gap-2" method="get">
    <input class="form-control form-control-sm" style="max-width: 320px" name="q" value="<?= e($q) ?>" placeholder="<?= e(__('search_product')) ?>" aria-label="<?= e(__('search')) ?>">
    <select class="form-select form-select-sm w-auto" name="stock" aria-label="<?= e(__('stock')) ?>">
        <option value=""><?= e(__('all')) ?></option>
        <option value="low" <?= $stock === 'low' ? 'selected' : '' ?>><?= e(__('dash_low_stock')) ?></option>
    </select>
    <button class="btn btn-sm btn-brand"><i class="bi bi-search"></i></button>
</form>
<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light"><tr><th><?= e(__('product')) ?></th><th><?= e(__('category')) ?></th><th class="text-end"><?= e(__('price')) ?></th><th class="text-end"><?= e(__('stock')) ?></th><th class="text-end"><?= e(__('commission')) ?></th><th><?= e(__('status')) ?></th><?php if ($canAdd): ?><th></th><?php endif; ?></tr></thead>
            <tbody>
            <?php if (!$rows): ?><tr><td colspan="7" class="text-center text-muted py-4"><?= e(__('no_records')) ?><?php if ($canAdd): ?><div class="mt-2"><a class="btn btn-brand btn-sm" href="<?= e(url('vendor-panel/products/create')) ?>"><i class="bi bi-plus-lg"></i> <?= e(__('vp_add')) ?></a></div><?php endif; ?></td></tr><?php endif; ?>
            <?php foreach ($rows as $p): [$rate, $scope] = Commission::rateFor($p); ?>
                <tr>
                    <td class="d-flex align-items-center gap-2">
                        <?php if ($p['image']): ?><img src="<?= e(url($p['image'])) ?>" alt="" class="thumb-sm rounded"><?php else: ?><span class="thumb-sm rounded bg-light d-inline-flex align-items-center justify-content-center"><i class="bi bi-capsule text-muted"></i></span><?php endif; ?>
                        <div class="min-w-0"><?php if ($p['status'] === 'active'): ?><a href="<?= e(url('product/' . rawurlencode($p['slug']))) ?>" target="_blank" rel="noopener"><?= e(tr($p['name_bn'], $p['name_en'])) ?></a><?php else: ?><?= e(tr($p['name_bn'], $p['name_en'])) ?><?php endif; ?>
                            <div class="text-muted"><?= e(trim(($p['generic_name'] ?? '') . ' ' . ($p['strength'] ?? ''))) ?><?= $p['sku'] ? ' · ' . e($p['sku']) : '' ?></div></div>
                    </td>
                    <td><?= e(tr($p['cat_bn'], $p['cat_en'])) ?></td>
                    <td class="text-end"><?= e(money($p['price'])) ?><?php if ((float) $p['mrp'] > (float) $p['price']): ?><div class="text-muted"><s><?= e(money($p['mrp'])) ?></s></div><?php endif; ?></td>
                    <td class="text-end"><?php if ((int) $p['track_stock']): ?><span class="badge text-bg-<?= (int) $p['stock_qty'] <= 0 ? 'danger' : ((int) $p['stock_qty'] <= (int) $p['low_stock_threshold'] ? 'warning' : 'light border') ?>"><?= e(num((int) $p['stock_qty'])) ?></span><?php else: ?>—<?php endif; ?>
                        <div class="text-muted"><?= e(__('sold_n', ['n' => num((int) $p['sold_count'])])) ?></div></td>
                    <td class="text-end"><?= e(num(number_format($rate, 2))) ?>%<div class="text-muted"><?= e(__('cscope_' . $scope)) ?></div></td>
                    <td><span class="badge text-bg-<?= $p['status'] === 'active' ? 'success' : ($p['status'] === 'pending' ? 'warning' : ($p['status'] === 'rejected' ? 'danger' : 'secondary')) ?>"><?= e(__('status_' . $p['status'])) ?></span>
                        <?php if ($p['status'] === 'pending'): ?><div class="text-muted" style="font-size:.75rem"><?= e(__('vp_waiting')) ?></div><?php endif; ?>
                        <?php if ($p['status'] === 'rejected' && $p['rejection_reason']): ?><div class="text-danger" style="font-size:.75rem;max-width:180px"><?= e($p['rejection_reason']) ?></div><?php endif; ?></td>
                    <?php if ($canAdd): ?>
                    <td class="text-end text-nowrap">
                        <?php if (!(int) $p['sizes']): ?>
                        <form class="d-inline-flex gap-1 align-items-center" method="post" action="<?= e(url('vendor-panel/products/' . (int) $p['id'] . '/stock')) ?>">
                            <?= csrf_field() ?>
                            <input class="form-control form-control-sm text-end" style="width:74px" name="stock" value="<?= (int) $p['stock_qty'] ?>" inputmode="numeric" aria-label="<?= e(__('stock')) ?>" title="<?= e(__('vp_stock_quick')) ?>">
                            <button class="btn btn-sm btn-outline-secondary" title="<?= e(__('vp_stock_quick')) ?>"><i class="bi bi-check2"></i></button>
                        </form>
                        <?php endif; ?>
                        <a class="btn btn-sm btn-outline-primary" href="<?= e(url('vendor-panel/products/' . (int) $p['id'] . '/edit')) ?>" title="<?= e(__('edit')) ?>"><i class="bi bi-pencil"></i></a>
                    </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<div class="mt-3"><?= $pager->links() ?></div>
