<?php
/** Remove demo data (super admin). Vars: $counts, $sellers */
$labels = [
    'users' => __('dd_t_customers'), 'orders' => __('orders'), 'order_items' => __('dd_t_order_items'), 'payments' => __('dd_t_payments'),
    'refunds' => __('refunds'), 'shipments' => __('dd_t_shipments'), 'fin_cod_collections' => __('dd_t_cod'),
    'vendor_wallet_transactions' => __('dd_t_wallet'), 'vendor_payouts' => __('dd_t_payouts'), 'addresses' => __('dd_t_addresses'),
    'carts' => __('dd_t_carts'), 'wishlists' => __('dd_t_wishlists'), 'reviews' => __('dd_t_reviews'), 'prescriptions' => __('dd_t_prescriptions'),
    'products' => __('products'), 'product_variants' => __('dd_t_variants'), 'product_images' => __('dd_t_images'),
    'inventory_batches' => __('dd_t_batches'), 'stock_movements' => __('dd_t_stock_moves'), 'purchase_orders' => __('dd_t_pos'),
    'grns' => __('dd_t_grns'), 'suppliers' => __('dd_t_suppliers'), 'account_entries' => __('dd_t_entries'),
    'fin_transactions' => __('dd_t_fin_txn'), 'fin_investments' => __('dd_t_investments'), 'fin_investors' => __('dd_t_investors'),
    'support_tickets' => __('dd_t_tickets'), 'contact_messages' => __('dd_t_contact'), 'notifications' => __('notifications'),
    'message_logs' => __('dd_t_msglog'), 'audit_logs' => __('dd_t_audit'), 'rate_limits' => __('dd_t_rate'), 'otp_codes' => __('dd_t_otp'),
];
?>
<?= View::partial('admin/settings/_nav', ['active' => 'demo_data']) ?>
<div class="alert alert-warning d-flex gap-2 small">
    <i class="bi bi-exclamation-triangle-fill fs-5"></i>
    <div><b><?= e(__('dd_title')) ?>.</b> <?= e(__('dd_intro')) ?></div>
</div>

<form method="post" action="<?= e(url('admin/settings/demo-data')) ?>" data-demo-wipe
      data-confirm="<?= e(__('dd_confirm_dialog')) ?>" data-confirm-danger="1">
    <?= csrf_field() ?>
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <span class="small text-muted"><?= e(__('dd_quick')) ?></span>
        <button type="button" class="btn btn-sm btn-outline-danger" data-dd-preset="keep_products"><i class="bi bi-capsule"></i> <?= e(__('dd_all_but_products')) ?></button>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-dd-preset="none"><i class="bi bi-x-lg"></i> <?= e(__('dd_select_none')) ?></button>
    </div>
    <div class="row g-3 mb-3">
        <?php foreach (DemoData::GROUPS as $g => $def): if ($g === 'sellers') { continue; } $rows = $counts[$g] ?? []; $total = array_sum($rows); ?>
            <div class="col-md-6 col-xl-4">
                <label class="card border-0 shadow-sm h-100 dd-card" for="dd_<?= e($g) ?>">
                    <div class="card-body">
                        <div class="form-check d-flex align-items-center gap-2 mb-2">
                            <input class="form-check-input mt-0" type="checkbox" name="groups[]" value="<?= e($g) ?>" id="dd_<?= e($g) ?>" data-needs="<?= e(implode(',', $def['needs'])) ?>">
                            <span class="fw-semibold"><i class="bi <?= e($def['icon']) ?> text-brand"></i> <?= e(__('dd_g_' . $g)) ?></span>
                            <span class="badge rounded-pill ms-auto <?= $total ? 'text-bg-danger' : 'text-bg-light border' ?>"><?= e(num($total)) ?></span>
                        </div>
                        <div class="small text-muted mb-1"><?= e(__('dd_h_' . $g)) ?></div>
                        <ul class="list-unstyled small mb-0 dd-counts">
                            <?php foreach ($rows as $t => $n): ?><li class="d-flex justify-content-between"><span><?= e($labels[$t] ?? $t) ?></span><span><?= e(num($n)) ?></span></li><?php endforeach; ?>
                        </ul>
                        <?php if ($def['needs']): ?><div class="small text-warning-emphasis mt-2" data-needs-note hidden><i class="bi bi-link-45deg"></i> <?= e(__('dd_also', ['groups' => implode(', ', array_map(static fn($n) => __('dd_g_' . $n), $def['needs']))])) ?></div><?php endif; ?>
                    </div>
                </label>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if ($sellers): ?>
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold"><i class="bi bi-shop text-brand"></i> <?= e(__('dd_g_sellers')) ?></div>
            <div class="card-body">
                <p class="small text-muted"><?= e(__('dd_h_sellers')) ?></p>
                <div class="row g-2">
                    <?php foreach ($sellers as $s): ?>
                        <div class="col-md-6 col-xl-4">
                            <div class="form-check border rounded px-5 py-2 mb-0">
                                <input class="form-check-input" type="checkbox" name="sellers[]" value="<?= (int) $s['id'] ?>" id="dds<?= (int) $s['id'] ?>" data-needs="orders,purchasing">
                                <label class="form-check-label small" for="dds<?= (int) $s['id'] ?>">
                                    <b><?= e($s['shop_name']) ?></b> <span class="text-muted">(<?= e($s['owner']) ?>)</span><br>
                                    <span class="text-muted"><?= e(__('dd_seller_products', ['n' => num((int) $s['products'])])) ?> · <?= e(__('vs_' . $s['status'])) ?></span>
                                </label>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="card border-danger shadow-sm">
        <div class="card-body">
            <ul class="small mb-3">
                <li><?= e(__('dd_keep')) ?></li>
                <li><?= e(__('dd_backup_note')) ?></li>
                <li><?= e(__('dd_files_note')) ?></li>
            </ul>
            <div class="row g-2 align-items-end">
                <div class="col-sm-4">
                    <label class="form-label small mb-1" for="ddConfirm"><?= e(__('dd_type_delete')) ?></label>
                    <input class="form-control" id="ddConfirm" name="confirm" autocomplete="off" placeholder="DELETE" required>
                </div>
                <div class="col-sm-4">
                    <label class="form-label small mb-1" for="ddPass"><?= e(__('dd_your_password')) ?></label>
                    <input class="form-control" type="password" id="ddPass" name="password" autocomplete="current-password" required>
                </div>
                <div class="col-sm-4">
                    <button class="btn btn-danger w-100" data-demo-wipe-btn disabled><i class="bi bi-trash3"></i> <?= e(__('dd_button')) ?></button>
                </div>
            </div>
        </div>
    </div>
</form>
