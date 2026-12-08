<?php
/**
 * Product card: stars · offer badge + wishlist on top, picture, name, details, price + "Buy" button at the bottom.
 * Vars: $p (Storefront::cards row), $wished (bool), optional $progress [sold, limit|null] for flash sale items (hover tooltip).
 */
$off = Storefront::offPercent($p);
$upTo = $off < 1 ? Storefront::variantOffPercent($p) : 0; // only another variant (e.g. the box) is on sale
$inStock = Storefront::inStock($p);
$link = Storefront::url($p);
$name = Storefront::name($p);
$sub = Storefront::subline($p);
$brand = tr($p['brand_name_bn'] ?? null, $p['brand_name'] ?? null);
$variant = tr($p['variant_bn'] ?? null, $p['variant_en'] ?? null);
$pack = $variant !== '' ? $variant : trim(($p['pack_size'] ?? '') . ' ' . __('unit_' . $p['unit']));
$wished = !empty($wished);
$rating = (float) ($p['rating_avg'] ?? 0);
$inCart = Cart::qtyByProduct()[(int) $p['id']] ?? 0; // already in this visitor's cart: the card shows it
$rated = (int) ($p['rating_count'] ?? 0) > 0;
// flash sale "sold" info: shown as a tooltip when the card is hovered (no bar on the card)
$soldTip = '';
if (!empty($progress) && (int) ($progress[0] ?? 0) > 0) {
    $soldTip = __('flash_sold_n', ['n' => num((int) $progress[0])]);
    if (!empty($progress[1])) {
        $soldTip .= ' · ' . num(min(100, (int) round($progress[0] / max(1, $progress[1]) * 100))) . '%';
    }
}
?>
<div class="sb-card sb-pc<?= $off > 0 && $p['is_flash'] ? ' has-flash' : ($off > 0 || $upTo > 0 || !empty($p['ship_label']) ? ' has-off' : '') ?><?= $soldTip !== '' ? ' has-tip' : '' ?><?= $inCart ? ' in-cart' : '' ?>" data-product="<?= (int) $p['id'] ?>"<?= $soldTip !== '' ? ' data-tip="' . e($soldTip) . '"' : '' ?>>
    <?php if ($off > 0 && $p['is_flash']): ?>
        <span class="sb-pc-off sb-rib-flash"><i class="bi bi-lightning-charge-fill"></i><?= e(__('badge_pct_off', ['n' => num($off)])) ?></span>
    <?php elseif ($off > 0): ?>
        <span class="sb-pc-off sb-rib-tag"><b><?= e(num($off)) ?>%</b><small><?= e(__('badge_off')) ?></small></span>
    <?php elseif ($upTo > 0): ?>
        <span class="sb-pc-off sb-rib-tag" title="<?= e(__('card_upto_off_help')) ?>"><?php if (__('badge_upto_top') !== ''): ?><small><?= e(__('badge_upto_top')) ?></small><?php endif; ?><b><?= e(num($upTo)) ?>%</b><small><?= e(__('badge_upto_bottom')) ?></small></span>
    <?php elseif (!empty($p['ship_label'])): ?>
        <span class="sb-pc-off sb-rib-tag sb-rib-ship" title="<?= e($p['ship_label']) ?>"><b><i class="bi bi-truck"></i></b><small><?= e(__('badge_free')) ?></small></span>
    <?php endif; ?>
    <div class="sb-pc-top">
        <span class="sb-pc-actions">
            <button type="button" class="sb-pc-wish<?= $wished ? ' on' : '' ?>" data-wish="<?= (int) $p['id'] ?>"
                    aria-pressed="<?= $wished ? 'true' : 'false' ?>" title="<?= e(__('wishlist')) ?>" aria-label="<?= e(__('wishlist')) ?>: <?= e($name) ?>">
                <i class="bi <?= $wished ? 'bi-heart-fill' : 'bi-heart' ?>"></i>
            </button>
        </span>
    </div>

    <span class="sb-pc-incart" data-incart-badge><i class="bi bi-check-circle-fill"></i> <?= e(__('card_in_cart')) ?><b data-incart-n><?= $inCart > 1 ? ' × ' . e(num($inCart)) : '' ?></b></span>
    <a href="<?= e($link) ?>" class="sb-pc-img" tabindex="-1" aria-hidden="true">
        <?php if ($p['image']): ?>
            <img src="<?= e(url($p['image'])) ?>" alt="" loading="lazy" decoding="async">
        <?php else: ?>
            <i class="bi bi-capsule"></i>
        <?php endif; ?>
    </a>

    <a href="<?= e($link) ?>" class="sb-pc-name"><?= e($name) ?></a>
    <div class="sb-pc-meta">
        <?php if ($sub !== '' || $pack !== ''): ?><span title="<?= e($sub) ?>"><?= e($sub !== '' ? $sub : $pack) ?></span><?php endif; ?>
        <?php if ($brand !== '' || $pack !== ''): ?><span><?= e($brand !== '' ? $brand : $pack) ?><?php if ((int) $p['requires_prescription']): ?> <b class="sb-rx" title="<?= e(__('rx_required')) ?>">Rx</b><?php endif; ?></span><?php endif; ?>
    </div>
    <div class="sb-pc-rating">
        <span class="sb-pc-stars<?= $rated ? '' : ' none' ?>" <?= $rated ? 'title="' . e(num(number_format($rating, 1))) . ' (' . e(num($p['rating_count'])) . ')"' : '' ?>
              aria-label="<?= e($rated ? __('rating_n_of_5', ['n' => num(number_format($rating, 1))]) : __('no_reviews_yet')) ?>">
            <?php for ($i = 1; $i <= 5; $i++): ?><i class="bi <?= $rated && $rating >= $i ? 'bi-star-fill' : ($rated && $rating >= $i - 0.5 ? 'bi-star-half' : 'bi-star') ?>"></i><?php endfor; ?>
        </span>
        <?php if ($rated): ?><small>(<?= e(num($p['rating_count'])) ?>)</small><?php endif; ?>
    </div>
    <?php if (!empty($p['offer_label']) || !empty($p['bogo_label'])): ?>
        <div class="sb-card-tag<?= !empty($p['bogo_label']) ? ' bogo' : '' ?>"><i class="bi <?= !empty($p['bogo_label']) ? 'bi-gift' : 'bi-tag' ?>"></i> <?= e($p['bogo_label'] ?: $p['offer_label']) ?></div>
    <?php elseif (!empty($p['ship_label'])): ?>
        <div class="sb-card-tag ship"><i class="bi bi-truck"></i> <?= e($p['ship_label']) ?></div>
    <?php endif; ?>

    <div class="sb-pc-price">
        <b><?= e(money($p['eff_price'])) ?></b>
        <?php if ($off > 0): ?><s><?= e(money($p['eff_mrp'])) ?></s><?php endif; ?>
    </div>
    <div class="sb-pc-foot">
        <small class="sb-pc-stock <?= $inStock ? 'in' : 'out' ?>"><i class="bi <?= $inStock ? 'bi-check2-circle' : 'bi-x-circle' ?>"></i> <?= e(__($inStock ? 'in_stock' : 'out_of_stock')) ?></small>
        <?php if ($inStock && !(int) $p['has_variants']): ?>
            <button type="button" class="sb-pc-btn" data-add-cart="<?= (int) $p['id'] ?>" aria-label="<?= e(__('add_to_cart')) ?>: <?= e($name) ?>"
                    data-txt-added="<?= e(__('card_added')) ?>" data-txt-in="<?= e(__('card_in_cart_n')) ?>"><?= $inCart ? '<i class="bi bi-cart-check-fill"></i> ' . e(__('card_in_cart_n', ['n' => num($inCart)])) : '<i class="bi bi-cart-plus"></i> ' . e(__('card_buy')) ?></button>
        <?php elseif ($inStock): ?>
            <a href="<?= e($link) ?>" class="sb-pc-btn"><i class="bi bi-ui-checks-grid"></i> <?= e(__('card_choose')) ?></a>
        <?php else: ?>
            <a href="<?= e($link) ?>" class="sb-pc-btn is-out"><i class="bi bi-eye"></i> <?= e(__('card_view')) ?></a>
        <?php endif; ?>
    </div>
</div>
