<?php
/** Product approvals, seller by seller. Vars: $groups (vendor id => products), $vendors (id => row), $waiting, $filters, $total */
$img = static fn(?string $p) => $p ? (str_starts_with($p, 'https://') ? $p : url($p)) : '';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h4 mb-0"><i class="bi bi-patch-check"></i> <?= e(__('pa_title')) ?>
            <?php if ($total): ?><span class="badge bg-warning text-dark align-middle"><?= e(num($total)) ?></span><?php endif; ?></h1>
        <div class="small text-muted"><?= e(__('pa_intro')) ?></div>
    </div>
    <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('admin/products')) ?>"><i class="bi bi-arrow-left"></i> <?= e(__('products')) ?></a>
</div>

<form class="card border-0 shadow-sm mb-3" method="get">
    <div class="card-body row g-2 align-items-end">
        <div class="col-12 col-md-5">
            <select class="form-select form-select-sm" name="vendor" onchange="this.form.submit()">
                <option value=""><?= e(__('pa_all_sellers')) ?> (<?= e(num($total)) ?>)</option>
                <?php foreach ($waiting as $w): ?>
                    <option value="<?= (int) $w['id'] ?>" <?= $filters['vendor'] === (int) $w['id'] ? 'selected' : '' ?>><?= e(tr($w['shop_name_bn'], $w['shop_name'])) ?> (<?= e(num((int) $w['n'])) ?>)</option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-12 col-md-5">
            <input class="form-control form-control-sm" name="q" value="<?= e($filters['q']) ?>" placeholder="<?= e(__('search_product')) ?>">
        </div>
        <div class="col-12 col-md-2 d-flex gap-1">
            <button class="btn btn-sm btn-brand flex-fill"><i class="bi bi-funnel"></i> <?= e(__('filter')) ?></button>
            <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('admin/products/approvals')) ?>" title="<?= e(__('reset')) ?>"><i class="bi bi-x-lg"></i></a>
        </div>
    </div>
</form>

<?php if (!$groups): ?>
    <div class="card border-0 shadow-sm"><div class="card-body text-center py-5 text-muted">
        <i class="bi bi-check2-circle display-5 text-success d-block mb-2"></i><?= e(__('pa_empty')) ?>
    </div></div>
<?php endif; ?>

<?php foreach ($groups as $vid => $items): $v = $vendors[$vid] ?? ['shop_name' => '#' . $vid, 'shop_name_bn' => null]; $shop = tr($v['shop_name_bn'] ?? null, (string) $v['shop_name']); ?>
<div class="card border-0 shadow-sm mb-4 pa-seller">
    <div class="card-header bg-white d-flex flex-wrap align-items-center gap-3 py-3">
        <span class="rounded-3 border bg-light d-inline-grid flex-shrink-0 overflow-hidden" style="width:52px;height:52px;place-items:center">
            <?php if (!empty($v['logo'])): ?><img src="<?= e($img($v['logo'])) ?>" alt="" style="width:100%;height:100%;object-fit:cover"><?php else: ?><i class="bi bi-shop fs-4 text-secondary"></i><?php endif; ?>
        </span>
        <div class="min-w-0 flex-grow-1">
            <div class="fw-bold fs-6"><a class="text-reset" href="<?= e(url('admin/vendors/' . $vid)) ?>"><?= e($shop) ?></a>
                <span class="badge bg-warning-subtle text-warning-emphasis"><?= e(__('pa_waiting_n', ['n' => num(count($items))])) ?></span>
                <?php if (($v['status'] ?? '') !== 'approved'): ?><span class="badge bg-danger-subtle text-danger"><?= e(__('vs_' . ($v['status'] ?? 'pending'))) ?></span><?php endif; ?></div>
            <div class="small text-muted">
                <i class="bi bi-person"></i> <?= e($v['owner'] ?? $v['contact_person'] ?? '—') ?>
                <?php if (!empty($v['phone'])): ?> · <i class="bi bi-telephone"></i> <a href="tel:<?= e($v['phone']) ?>"><?= e($v['phone']) ?></a><?php endif; ?>
                <?php if (!empty($v['email'] ?: ($v['owner_email'] ?? ''))): ?> · <i class="bi bi-envelope"></i> <?= e($v['email'] ?: $v['owner_email']) ?><?php endif; ?>
                · <span class="text-success"><?= e(__('pa_live_n', ['n' => num((int) ($v['live_count'] ?? 0))])) ?></span>
                <?php if ((int) ($v['rejected_count'] ?? 0)): ?> · <span class="text-danger"><?= e(__('pa_rejected_n', ['n' => num((int) $v['rejected_count'])])) ?></span><?php endif; ?>
            </div>
        </div>
        <div class="d-flex gap-2">
            <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('admin/products') . '?vendor=' . $vid) ?>"><i class="bi bi-list-ul"></i> <?= e(__('pa_all_products')) ?></a>
            <form method="post" action="<?= e(url('admin/products/approvals')) ?>" data-confirm="<?= e(__('pa_confirm_all', ['n' => num(count($items)), 'shop' => $shop])) ?>">
                <?= csrf_field() ?><input type="hidden" name="action" value="approve"><input type="hidden" name="all" value="1"><input type="hidden" name="vendor_id" value="<?= (int) $vid ?>">
                <button class="btn btn-sm btn-success"><i class="bi bi-check2-all"></i> <?= e(__('pa_approve_all')) ?></button>
            </form>
        </div>
    </div>
    <form method="post" action="<?= e(url('admin/products/approvals')) ?>" data-pa-form>
        <?= csrf_field() ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light"><tr>
                    <th style="width:34px"><input type="checkbox" class="form-check-input" data-pa-all aria-label="<?= e(__('select_all')) ?>"></th>
                    <th><?= e(__('product')) ?></th>
                    <th class="d-none d-md-table-cell"><?= e(__('category')) ?></th>
                    <th class="text-end"><?= e(__('price')) ?></th>
                    <th class="text-end d-none d-lg-table-cell"><?= e(__('stock')) ?></th>
                    <th class="d-none d-lg-table-cell"><?= e(__('pa_submitted')) ?></th>
                    <th class="text-end"><?= e(__('actions')) ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($items as $p): $name = tr($p['name_bn'], $p['name_en']); ?>
                    <tr>
                        <td><input type="checkbox" class="form-check-input" name="ids[]" value="<?= (int) $p['id'] ?>" aria-label="<?= e($name) ?>"></td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <span class="rounded border bg-light d-inline-grid flex-shrink-0 overflow-hidden" style="width:44px;height:44px;place-items:center">
                                    <?php if ($p['image']): ?><img src="<?= e($img($p['image'])) ?>" alt="" style="width:100%;height:100%;object-fit:contain" loading="lazy"><?php else: ?><i class="bi bi-image text-secondary"></i><?php endif; ?>
                                </span>
                                <div class="min-w-0">
                                    <div class="fw-semibold"><?= e($name) ?> <?= $p['strength'] ? '<span class="text-muted small">' . e($p['strength']) . '</span>' : '' ?>
                                        <?php if ((int) $p['requires_prescription']): ?><span class="badge bg-danger-subtle text-danger">Rx</span><?php endif; ?>
                                        <?php if ((int) $p['edits']): ?><span class="badge bg-info-subtle text-info-emphasis" title="<?= e(__('pa_edited_help')) ?>"><?= e(__('pa_edited')) ?></span><?php else: ?><span class="badge bg-primary-subtle text-primary"><?= e(__('pa_new')) ?></span><?php endif; ?></div>
                                    <div class="small text-muted"><?= e(trim(($p['generic_name'] ?? '') . ' · ' . tr($p['brand_bn'], (string) $p['brand_en']), ' ·')) ?><?= $p['sku'] ? ' · SKU ' . e($p['sku']) : '' ?></div>
                                </div>
                            </div>
                        </td>
                        <td class="d-none d-md-table-cell small"><?= e(tr($p['cat_bn'], (string) $p['cat_en'])) ?></td>
                        <td class="text-end text-nowrap"><b><?= e(money($p['price'])) ?></b><?php if ((float) $p['mrp'] > (float) $p['price']): ?><div class="small text-muted text-decoration-line-through"><?= e(money($p['mrp'])) ?></div><?php endif; ?></td>
                        <td class="text-end d-none d-lg-table-cell"><?= e(num((int) $p['stock_qty'])) ?></td>
                        <td class="d-none d-lg-table-cell small"><?= e(dt($p['updated_at'] ?: $p['created_at'])) ?></td>
                        <td class="text-end text-nowrap">
                            <a class="btn btn-sm btn-outline-primary" href="<?= e(url('admin/products/' . $p['id'] . '/edit')) ?>" title="<?= e(__('pa_review')) ?>"><i class="bi bi-eye"></i></a>
                            <button class="btn btn-sm btn-success" name="action" value="approve" data-pa-one="<?= (int) $p['id'] ?>" title="<?= e(__('approve')) ?>"><i class="bi bi-check-lg"></i></button>
                            <button type="button" class="btn btn-sm btn-outline-danger" data-pa-reject="<?= (int) $p['id'] ?>" title="<?= e(__('reject')) ?>"><i class="bi bi-x-lg"></i></button>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="card-footer bg-white d-flex flex-wrap gap-2 align-items-center">
            <span class="small text-muted me-auto"><?= e(__('pa_selected_hint')) ?></span>
            <input type="hidden" name="reason" value="">
            <button class="btn btn-sm btn-success" name="action" value="approve"><i class="bi bi-check2"></i> <?= e(__('pa_approve_selected')) ?></button>
            <button type="button" class="btn btn-sm btn-outline-danger" data-pa-reject="selected"><i class="bi bi-x"></i> <?= e(__('pa_reject_selected')) ?></button>
        </div>
    </form>
</div>
<?php endforeach; ?>

<script>
(() => {
    const ask = <?= json_encode(__('pa_reason_prompt'), JSON_UNESCAPED_UNICODE) ?>;
    document.querySelectorAll('[data-pa-form]').forEach((f) => {
        const boxes = () => f.querySelectorAll('input[name="ids[]"]');
        const all = f.querySelector('[data-pa-all]');
        all.addEventListener('change', () => boxes().forEach((b) => { b.checked = all.checked; }));
        // a row's own button acts on that row only
        f.querySelectorAll('[data-pa-one]').forEach((btn) => btn.addEventListener('click', () => {
            boxes().forEach((b) => { b.checked = b.value === btn.dataset.paOne; });
        }));
        f.querySelectorAll('[data-pa-reject]').forEach((btn) => btn.addEventListener('click', () => {
            if (btn.dataset.paReject !== 'selected') boxes().forEach((b) => { b.checked = b.value === btn.dataset.paReject; });
            if (![...boxes()].some((b) => b.checked)) return;
            SBDialog.prompt(ask, { required: true, multiline: true, danger: true, icon: 'bi-x-octagon' }).then((r) => {
                if (!r || !r.trim()) return;
                f.querySelector('input[name="reason"]').value = r.trim();
                const a = document.createElement('input');
                a.type = 'hidden'; a.name = 'action'; a.value = 'reject';
                f.append(a);
                f.submit();
            });
        }));
    });
})();
</script>
