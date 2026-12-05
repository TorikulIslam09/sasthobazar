<?php
/**
 * Offer products table (same idea as the flash sale product list): search by name / SKU, add one by one, remove.
 * The chosen product ids go in the hidden "applies_products" field (OfferForm::parse() reads it).
 * Vars: $refs (ids / SKUs already chosen), $vendorId (seller form: only own products), $lookup (search URL), $error (?string)
 */
$rows = OfferForm::productRows((string) $refs, $vendorId ?? null);
$rowHtml = static function (array $r): string {
    ob_start(); ?>
    <tr data-op-row="<?= (int) $r['id'] ?>" data-price="<?= e((string) $r['price']) ?>" data-mrp="<?= e((string) $r['mrp']) ?>">
        <td>
            <div class="d-flex align-items-center gap-2">
                <?php if ($r['image']): ?><img src="<?= e($r['image']) ?>" alt="" class="op-thumb"><?php else: ?><span class="op-thumb op-thumb-ph"><i class="bi bi-box"></i></span><?php endif; ?>
                <div class="min-w-0">
                    <div class="fw-semibold text-truncate"><?= e($r['name']) ?><?php if ($r['inactive']): ?> <span class="badge text-bg-secondary"><?= e(__('inactive')) ?></span><?php endif; ?></div>
                    <div class="small text-muted"><?= e($r['sku'] !== '' ? $r['sku'] : '#' . $r['id']) ?></div>
                </div>
            </div>
        </td>
        <td class="text-end text-nowrap"><?= e($r['mrp_text']) ?><?php if ($r['price'] < $r['mrp']): ?><div class="small text-muted"><?= e(__('sale_price')) ?>: <?= e($r['price_text']) ?></div><?php endif; ?></td>
        <td class="text-nowrap" data-op-after>—</td>
        <td class="text-end"><button type="button" class="btn btn-sm btn-outline-danger" data-op-remove title="<?= e(__('remove')) ?>" aria-label="<?= e(__('remove')) ?>"><i class="bi bi-trash"></i></button></td>
    </tr>
    <?php return (string) ob_get_clean();
};
?>
<div class="op-box<?= !empty($error) ? ' is-invalid' : '' ?>" data-offer-picker data-lookup="<?= e($lookup) ?>"
     data-txt-none="<?= e(__('op_no_match')) ?>" data-txt-added="<?= e(__('op_already_added')) ?>" data-txt-off="<?= e(__('pct_off', ['n' => '{n}'])) ?>"
     data-txt-ship="<?= e(__('op_free_delivery')) ?>" data-txt-bogo="<?= e(__('op_bogo_note')) ?>" data-currency="<?= e(money(0)) ?>">
    <input type="hidden" name="applies_products" value="<?= e(implode(', ', array_column($rows, 'id'))) ?>" data-op-input>
    <div class="op-head">
        <span class="fw-semibold"><i class="bi bi-box-seam"></i> <?= e(__('op_title')) ?></span>
        <span class="badge text-bg-light border" data-op-count><?= e(num(count($rows))) ?></span>
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0 op-table">
            <thead class="table-light small">
                <tr><th><?= e(__('product')) ?></th><th class="text-end"><?= e(__('regular_price')) ?></th><th><?= e(__('op_price_after')) ?></th><th></th></tr>
            </thead>
            <tbody data-op-body>
                <?php foreach ($rows as $r): ?><?= $rowHtml($r) ?><?php endforeach; ?>
                <tr class="op-empty" data-op-empty <?= $rows ? 'hidden' : '' ?>><td colspan="4" class="text-center text-muted small py-3"><?= e(__('op_empty')) ?></td></tr>
            </tbody>
        </table>
    </div>
    <div class="op-add">
        <label class="form-label small fw-semibold mb-1" for="opSearch"><?= e(__('op_add_label')) ?></label>
        <div class="position-relative">
            <i class="bi bi-search op-search-ic"></i>
            <input type="search" class="form-control" id="opSearch" data-op-search autocomplete="off" placeholder="<?= e(__('op_search_ph')) ?>">
            <div class="op-results list-group shadow" data-op-results hidden></div>
        </div>
        <div class="form-text"><?= e(__('op_help')) ?></div>
    </div>
</div>
<?php if (!empty($error)): ?><div class="invalid-feedback d-block"><?= e($error) ?></div><?php endif; ?>
