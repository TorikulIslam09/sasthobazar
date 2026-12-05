<?php
/**
 * Vendor reports. Vars: $period, $at, $label, $prev, $next, $isCurrent, $placed, $earned, $refunds, $chart, $top, $byCategory, $orders, $rates, $wallet
 */
$link = static fn(array $q) => url('vendor-panel/reports') . '?' . http_build_query($q);
$pct = static fn($v) => num(rtrim(rtrim(number_format((float) $v, 2), '0'), '.')) . '%';
$sales = (float) $placed['sales'];
$commission = (float) $earned['commission'];
$deliveredSales = (float) $earned['delivered_sales'];
$effective = $deliveredSales > 0 ? $commission / $deliveredSales * 100 : null;
$statusCls = ['delivered' => 'success', 'cancelled' => 'danger', 'returned' => 'warning', 'shipped' => 'info', 'out_for_delivery' => 'info'];
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h4 mb-0"><i class="bi bi-graph-up-arrow"></i> <?= e(__('vr_title')) ?></h1>
        <span class="small text-muted"><?= e(__('vr_intro')) ?></span>
    </div>
    <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('vendor-panel/reports/export') . '?' . http_build_query(['period' => $period, 'at' => $at])) ?>"><i class="bi bi-download"></i> <?= e(__('vr_download')) ?></a>
</div>

<div class="card border-0 shadow-sm mb-3">
    <div class="card-body d-flex flex-wrap align-items-center gap-2 py-2">
        <div class="btn-group btn-group-sm" role="group" aria-label="<?= e(__('vr_period')) ?>">
            <?php foreach (VendorReportController::PERIODS as $pp): ?>
                <a class="btn <?= $pp === $period ? 'btn-brand' : 'btn-outline-secondary' ?>" href="<?= e($link(['period' => $pp, 'at' => $at])) ?>"><?= e(__('vr_p_' . $pp)) ?></a>
            <?php endforeach; ?>
        </div>
        <div class="d-flex align-items-center gap-1 ms-md-3">
            <a class="btn btn-sm btn-light border" href="<?= e($link(['period' => $period, 'at' => $prev])) ?>" aria-label="<?= e(__('previous')) ?>"><i class="bi bi-chevron-left"></i></a>
            <span class="fw-semibold px-2"><?= e($label) ?></span>
            <a class="btn btn-sm btn-light border <?= $isCurrent ? 'disabled' : '' ?>" href="<?= e($link(['period' => $period, 'at' => $next])) ?>" aria-label="<?= e(__('next')) ?>"><i class="bi bi-chevron-right"></i></a>
        </div>
        <?php if (!$isCurrent): ?><a class="btn btn-sm btn-link" href="<?= e($link(['period' => $period])) ?>"><?= e(__('vr_this_' . $period)) ?></a><?php endif; ?>
    </div>
</div>

<div class="row g-3 mb-3">
    <?php foreach ([
        ['vr_sales', money($sales), __('vr_orders_n', ['n' => num((int) $placed['active_orders'])]) . ' · ' . __('vr_items_n', ['n' => num((int) $placed['items'])]), 'bi-cart-check', 'primary'],
        ['vr_commission', money($commission), $effective !== null ? __('vr_effective', ['rate' => $pct($effective)]) : __('vr_on_delivered'), 'bi-bank', 'danger'],
        ['vr_earning', money($earned['earning']), __('vr_delivered_n', ['n' => num((int) $earned['delivered'])]), 'bi-cash-stack', 'success'],
        ['vr_cancel_return', num((int) $placed['cancelled']) . ' / ' . num((int) $refunds['n']), __('vr_refunded', ['amount' => money($refunds['amount'])]), 'bi-arrow-counterclockwise', 'warning'],
    ] as [$k, $value, $sub, $icon, $c]): ?>
        <div class="col-6 col-xl-3">
            <div class="card stat-card border-0 shadow-sm h-100 border-start border-4 border-<?= $c ?>">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="stat-icon text-<?= $c ?>"><i class="bi <?= $icon ?>"></i></div>
                    <div class="min-w-0"><div class="small text-muted"><?= e(__($k)) ?></div><div class="fs-5 fw-bold text-dark"><?= e($value) ?></div><div class="small text-muted"><?= e($sub) ?></div></div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="row g-3 mb-3">
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-semibold"><?= e(__('vr_chart')) ?> · <?= e($label) ?></div>
            <div class="card-body"><div style="height:280px"><canvas data-chart="<?= e(json_encode($chart, JSON_UNESCAPED_UNICODE)) ?>"></canvas></div>
                <div class="small text-muted mt-2"><?= e(__('vr_chart_help')) ?></div></div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-semibold"><i class="bi bi-calculator"></i> <?= e(__('vr_money_flow')) ?></div>
            <div class="card-body small">
                <table class="table table-sm mb-2">
                    <tr><td><?= e(__('vr_delivered_sales')) ?></td><td class="text-end"><?= e(money($deliveredSales)) ?></td></tr>
                    <tr><td><?= e(__('vr_commission_to', ['shop' => __('app_name')])) ?></td><td class="text-end text-danger">− <?= e(money($commission)) ?></td></tr>
                    <tr class="fw-bold"><td><?= e(__('vr_earning')) ?></td><td class="text-end text-success"><?= e(money($earned['earning'])) ?></td></tr>
                </table>
                <div class="d-flex justify-content-between"><span class="text-muted"><?= e(__('vr_wallet_available')) ?></span><b><?= e(money($wallet['balance'] ?? 0)) ?></b></div>
                <div class="d-flex justify-content-between"><span class="text-muted"><?= e(__('vr_wallet_pending')) ?></span><span><?= e(money($wallet['pending_balance'] ?? 0)) ?></span></div>
                <a class="btn btn-sm btn-outline-success w-100 mt-3" href="<?= e(url('vendor-panel/payouts')) ?>"><i class="bi bi-wallet2"></i> <?= e(__('wallet_payouts')) ?></a>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-semibold"><i class="bi bi-trophy"></i> <?= e(__('vr_top_products')) ?></div>
            <div class="table-responsive"><table class="table table-sm align-middle mb-0">
                <thead class="table-light"><tr><th><?= e(__('product')) ?></th><th class="text-end"><?= e(__('quantity')) ?></th><th class="text-end"><?= e(__('vr_sales')) ?></th></tr></thead>
                <tbody>
                <?php if (!$top): ?><tr><td colspan="3" class="text-center text-muted py-3"><?= e(__('vr_no_sales')) ?></td></tr><?php endif; ?>
                <?php foreach ($top as $i => $t): ?>
                    <tr><td><span class="text-muted"><?= e(num($i + 1)) ?>.</span> <?= e($t['product_name']) ?></td><td class="text-end"><?= e(num((int) $t['qty'])) ?></td><td class="text-end"><?= e(money($t['amount'])) ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-semibold"><i class="bi bi-bank"></i> <?= e(__('vr_commission_by_cat')) ?></div>
            <div class="table-responsive"><table class="table table-sm align-middle mb-0">
                <thead class="table-light"><tr><th><?= e(__('category')) ?></th><th class="text-end"><?= e(__('vr_rate')) ?></th><th class="text-end"><?= e(__('vr_sales')) ?></th><th class="text-end"><?= e(__('commission')) ?></th></tr></thead>
                <tbody>
                <?php if (!$byCategory): ?><tr><td colspan="4" class="text-center text-muted py-3"><?= e(__('vr_no_delivered')) ?></td></tr><?php endif; ?>
                <?php foreach ($byCategory as $c): ?>
                    <tr><td><?= e(tr($c['cat_bn'], (string) $c['cat_en'])) ?></td><td class="text-end"><?= e($pct($c['rate'])) ?></td><td class="text-end"><?= e(money($c['sales'])) ?></td><td class="text-end text-danger"><?= e(money($c['commission'])) ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        </div>
    </div>
</div>

<div class="card border-0 shadow-sm mb-3" id="rates">
    <div class="card-header bg-white fw-semibold"><i class="bi bi-percent"></i> <?= e(__('vr_rates_title')) ?></div>
    <div class="card-body">
        <div class="d-flex flex-wrap align-items-center gap-3 mb-2">
            <div class="display-6 fw-bold text-brand"><?= e($pct($rates['rate'])) ?></div>
            <div class="small"><b><?= e(__('vr_rate_default')) ?></b><div class="text-muted"><?= e(__('cscope_' . $rates['scope'])) ?> · <?= e(__('vr_rate_example', ['amount' => money(1000), 'fee' => money(1000 * $rates['rate'] / 100), 'earn' => money(1000 - 1000 * $rates['rate'] / 100)])) ?></div></div>
        </div>
        <?php if ($rates['categories']): ?>
            <div class="small fw-semibold mt-3 mb-1"><?= e(__('vr_rate_categories')) ?></div>
            <div class="d-flex flex-wrap gap-2">
                <?php foreach ($rates['categories'] as $c): ?>
                    <span class="badge rounded-pill <?= (int) $c['mine'] ? 'bg-primary-subtle text-primary-emphasis' : 'bg-light text-dark border' ?>"><?= e(tr($c['name_bn'], $c['name_en'])) ?>: <?= e($pct($c['commission_rate'])) ?></span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php if ($rates['products']): ?>
            <div class="small fw-semibold mt-3 mb-1"><?= e(__('vr_rate_products')) ?></div>
            <div class="d-flex flex-wrap gap-2">
                <?php foreach ($rates['products'] as $p): ?><span class="badge rounded-pill bg-warning-subtle text-warning-emphasis"><?= e(tr($p['name_bn'], $p['name_en'])) ?>: <?= e($pct($p['commission_rate'])) ?></span><?php endforeach; ?>
            </div>
        <?php endif; ?>
        <div class="small text-muted mt-3"><?= e(__('vr_rate_rule')) ?></div>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white fw-semibold d-flex justify-content-between"><span><i class="bi bi-receipt"></i> <?= e(__('vr_orders')) ?> · <?= e($label) ?></span><span class="text-muted small"><?= e(num(count($orders))) ?></span></div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light"><tr>
                <th><?= e(__('order_no')) ?></th><th><?= e(__('date')) ?></th><th><?= e(__('status')) ?></th><th class="text-end"><?= e(__('quantity')) ?></th>
                <th class="text-end"><?= e(__('vr_sales')) ?></th><th class="text-end"><?= e(__('commission')) ?></th><th class="text-end"><?= e(__('vr_earning')) ?></th>
            </tr></thead>
            <tbody>
            <?php if (!$orders): ?><tr><td colspan="7" class="text-center text-muted py-4"><?= e(__('vr_no_orders')) ?></td></tr><?php endif; ?>
            <?php foreach ($orders as $o): $cancel = $o['status'] === 'cancelled'; ?>
                <tr class="<?= $cancel ? 'text-muted' : '' ?>">
                    <td><a href="<?= e(url('vendor-panel/orders/' . $o['id'])) ?>" class="fw-semibold"><?= e($o['sub_order_no']) ?></a></td>
                    <td class="text-nowrap"><?= e(dt($o['placed_at'], 'd M, h:i A')) ?></td>
                    <td><span class="badge bg-<?= $statusCls[$o['status']] ?? 'secondary' ?>-subtle text-<?= $statusCls[$o['status']] ?? 'secondary' ?>-emphasis"><?= e(__('os_' . $o['status'])) ?></span></td>
                    <td class="text-end"><?= e(num((int) $o['qty'])) ?></td>
                    <td class="text-end <?= $cancel ? 'text-decoration-line-through' : '' ?>"><?= e(money((float) $o['subtotal'] - (float) $o['discount_total'])) ?></td>
                    <td class="text-end text-danger"><?= $cancel ? '—' : '− ' . e(money($o['commission_amount'])) ?></td>
                    <td class="text-end fw-semibold <?= $cancel ? '' : 'text-success' ?>"><?= $cancel ? '—' : e(money($o['vendor_earning'])) ?>
                        <?php if (!$cancel && $o['status'] !== 'delivered'): ?><div class="fw-normal text-muted" style="font-size:11px"><?= e(__('vr_after_delivery')) ?></div><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script src="<?= e(asset('assets/js/charts.js')) ?>" defer></script>
