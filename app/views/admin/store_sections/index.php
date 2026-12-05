<?php
/** Store sections list: drag or use the arrows to reorder, then save. Vars: $sections, $totals (id => count|null), $brands */
$canAdd = can('store_sections.create');
$canEdit = can('store_sections.edit');
$canDel = can('store_sections.delete');
$cats = Category::allById();
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0"><i class="bi bi-shop-window"></i> <?= e(__('store_sections')) ?></h1>
    <div class="d-flex gap-2">
        <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('store')) ?>" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right"></i> <?= e(__('store')) ?></a>
        <?php if ($canAdd): ?><a class="btn btn-brand btn-sm" href="<?= e(url('admin/store-sections/create')) ?>"><i class="bi bi-plus-lg"></i> <?= e(__('add_section')) ?></a><?php endif; ?>
    </div>
</div>
<div class="alert alert-light border small"><i class="bi bi-info-circle"></i> <?= e(__('ss_help')) ?></div>

<form method="post" action="<?= e(url('admin/store-sections/reorder')) ?>" class="card border-0 shadow-sm" data-ss-sort>
    <?= csrf_field() ?>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light"><tr><th style="width:70px"></th><th><?= e(__('title')) ?></th><th><?= e(__('ss_source')) ?></th><th class="text-end"><?= e(__('ss_products_now')) ?></th><th class="text-end"><?= e(__('ss_max_items')) ?></th><th></th></tr></thead>
            <tbody data-ss-body>
            <?php foreach ($sections as $s):
                $sid = (int) $s['id'];
                $ref = '';
                if ($s['source'] === 'category') {
                    $ref = isset($cats[(int) $s['ref_id']]) ? Category::pathOf((int) $s['ref_id']) : '—';
                } elseif ($s['source'] === 'brand') {
                    $ref = isset($brands[(int) $s['ref_id']]) ? Brand::label($brands[(int) $s['ref_id']]) : '—';
                }
                $n = $totals[$sid]; ?>
                <tr class="<?= (int) $s['is_active'] ? '' : 'text-muted' ?>" draggable="<?= $canEdit ? 'true' : 'false' ?>" data-ss-row>
                    <td class="text-nowrap">
                        <input type="hidden" name="order[]" value="<?= $sid ?>">
                        <?php if ($canEdit): ?>
                            <span class="text-muted me-1" style="cursor:grab" aria-hidden="true"><i class="bi bi-grip-vertical"></i></span>
                            <button type="button" class="btn btn-sm btn-link p-0" data-ss-move="-1" aria-label="<?= e(__('move_up')) ?>"><i class="bi bi-arrow-up"></i></button>
                            <button type="button" class="btn btn-sm btn-link p-0" data-ss-move="1" aria-label="<?= e(__('move_down')) ?>"><i class="bi bi-arrow-down"></i></button>
                        <?php endif; ?>
                    </td>
                    <td><?php if ($s['icon']): ?><i class="bi <?= e($s['icon']) ?> me-1"></i><?php endif; ?><b><?= e(StoreSection::title($s)) ?></b>
                        <?php if (!(int) $s['is_active']): ?><span class="badge text-bg-secondary"><?= e(__('inactive')) ?></span><?php endif; ?>
                        <div class="text-muted font-monospace">/store/<?= e($s['slug']) ?></div></td>
                    <td><?= e(__('ss_src_' . $s['source'])) ?><?= $ref !== '' ? '<div class="text-muted">' . e($ref) . '</div>' : '' ?></td>
                    <td class="text-end"><?php if ($n === null): ?><span class="text-danger">—</span><?php elseif ($n === 0): ?><span class="badge text-bg-warning"><?= e(num(0)) ?></span><?php else: ?><a href="<?= e(StoreSection::url($s)) ?>" target="_blank" rel="noopener"><?= e(num($n)) ?></a><?php endif; ?></td>
                    <td class="text-end"><?= e(num((int) $s['max_items'])) ?></td>
                    <td class="text-end text-nowrap">
                        <?php if ($canEdit): ?>
                            <a class="btn btn-sm btn-outline-primary" href="<?= e(url('admin/store-sections/' . $sid . '/edit')) ?>"><i class="bi bi-pencil"></i></a>
                            <button class="btn btn-sm btn-outline-secondary" formaction="<?= e(url('admin/store-sections/' . $sid . '/toggle')) ?>" title="<?= e((int) $s['is_active'] ? __('deactivate') : __('activate')) ?>"><i class="bi <?= (int) $s['is_active'] ? 'bi-eye-slash' : 'bi-eye' ?>"></i></button>
                        <?php endif; ?>
                        <?php if ($canDel): ?>
                            <button class="btn btn-sm btn-outline-danger" formaction="<?= e(url('admin/store-sections/' . $sid . '/delete')) ?>" data-ss-delete="<?= e(__('confirm_delete_named', ['name' => StoreSection::title($s)])) ?>" title="<?= e(__('delete')) ?>"><i class="bi bi-trash"></i></button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($canEdit && $sections): ?>
        <div class="card-footer bg-white d-flex justify-content-end"><button class="btn btn-brand btn-sm" data-ss-save disabled><i class="bi bi-check2"></i> <?= e(__('ss_save_order')) ?></button></div>
    <?php endif; ?>
</form>
