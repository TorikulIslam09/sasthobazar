<?php
/**
 * Product detail.
 * Vars: $p, $images, $variants (each with 'pricing'), $selected, $pricing, $crumbs, $reviews, $reviewTotal,
 *       $reviewPage, $reviewPages, $breakdown, $myReview, $errors, $alternatives, $related, $wished
 */
$name = Storefront::name($p);
$link = Storefront::url($p);
$isWished = isset($wished[(int) $p['id']]);
$brand = tr($p['brand_name_bn'], $p['brand_name']);
$seller = $p['vendor_id'] ? tr($p['shop_name_bn'], $p['shop_name']) : __('app_name');
$threshold = (int) $p['low_stock_threshold'];

/** [state, text] for a stock quantity. */
$stock = static function (int $qty) use ($p, $threshold): array {
    if (!(int) $p['track_stock']) {
        return ['in', __('in_stock')];
    }
    if ($qty <= 0) {
        return ['out', __('out_of_stock')];
    }
    if ($qty <= $threshold) {
        return ['low', __('only_n_left', ['n' => num($qty)])];
    }
    return ['in', __('in_stock')];
};
[$stockState, $stockText] = $stock((int) ($selected['stock_qty'] ?? $p['stock_qty']));
$flash = $pricing['flash'];

$maxQty = (int) ($p['max_order_qty'] ?: 99);
$minQty = max(1, (int) $p['min_order_qty']);
// fields of the product's type (Admin → Product types): short ones in a "Specifications" table, long ones as sections.
// Generic name, strength, dosage form and pack size are already shown at the top.
$typeRows = isset($p['id'], $p['product_type']) ? ProductType::display($p, ['generic_name', 'strength', 'dosage_form', 'pack_size']) : [];
$specs = array_filter($typeRows, static fn($r) => !$r[2]);
$info = array_filter(['description' => [__('description'), $p['description'] ?: $p['short_description']]], static fn($x) => trim((string) $x[1]) !== '');
if ($specs) {
    $info['specs'] = [__('pt_specifications'), ''];
}
foreach ($typeRows as $k => [$label, $text, $long]) {
    if ($long) {
        $info[$k] = [$label, $text];
    }
}
// "Sourcing" tab: the product's source (name + note of an external source, when the product form allows showing it)
// and / or the sourcing text written in the product form. Nothing to show = no tab. The supplier reference is never shown.
$srcShow = ($p['source_type'] ?? 'own') === 'external' && (int) ($p['source_public'] ?? 1) === 1;
$srcName = $srcShow ? trim((string) ($p['source_name'] ?? '')) : '';
$srcNote = $srcShow ? trim((string) ($p['source_notes'] ?? '')) : '';
$srcText = trim((string) ($p['sourcing_info'] ?? ''));
if ($srcName !== '' || $srcNote !== '' || $srcText !== '') {
    $info['sourcing'] = [__('srcg_tab'), $srcText];
}
// plain text with web addresses made clickable (opens in a new tab, not followed by search engines)
$linkify = static fn(string $t): string => (string) preg_replace('#(https?://[^\s<]+[^\s<.,;:!?)])#i', '<a href="$1" target="_blank" rel="nofollow noopener">$1</a>', nl2br(e($t)));

$avg = (float) $p['rating_avg'];
$stars = static function (float $r): string {
    $html = '';
    for ($i = 1; $i <= 5; $i++) {
        $cls = $r >= $i ? 'bi-star-fill' : ($r >= $i - 0.5 ? 'bi-star-half' : 'bi-star');
        $html .= '<i class="bi ' . $cls . '"></i>';
    }
    return $html;
};
$cardRow = static function (array $items) use ($wished): string {
    $html = '';
    foreach ($items as $it) {
        $html .= View::partial('shop/_card', ['p' => $it, 'wished' => isset($wished[(int) $it['id']])]);
    }
    return $html;
};
$err = static fn(string $f) => isset($errors[$f]) ? '<div class="invalid-feedback d-block">' . e($errors[$f]) . '</div>' : '';
?>
<nav class="sb-crumbs" aria-label="breadcrumb">
    <a href="<?= e(url('/')) ?>"><?= e(__('home')) ?></a>
    <?php foreach ($crumbs as $c): ?> › <a href="<?= e(url('category/' . rawurlencode($c['slug']))) ?>"><?= e(Category::label($c)) ?></a><?php endforeach; ?>
    › <span><?= e($name) ?></span>
</nav>

<div class="sb-block">
    <div class="sb-pd">
        <!-- Gallery -->
        <div class="sb-gallery">
            <div class="sb-gallery-main">
                <span class="sb-off sb-off-lg<?= $flash ? ' sb-off-flash' : '' ?>" data-pd-offbadge <?= $pricing['off'] > 0 ? '' : 'hidden' ?>><?= $pricing['off'] > 0 ? e(__('pct_off', ['n' => num($pricing['off'])])) : '' ?></span>
                <?php if ($pricing['off'] < 1 && Promo::freeShipFor($p)): ?><span class="sb-off sb-off-lg sb-off-ship"><i class="bi bi-truck"></i> <?= e(__('coupon_free_shipping')) ?></span><?php endif; ?>
                <button type="button" class="sb-wish sb-wish-lg<?= $isWished ? ' on' : '' ?>" data-wish="<?= (int) $p['id'] ?>" aria-pressed="<?= $isWished ? 'true' : 'false' ?>" aria-label="<?= e(__('wishlist')) ?>">
                    <i class="bi <?= $isWished ? 'bi-heart-fill' : 'bi-heart' ?>"></i>
                </button>
                <?php if ($images): ?>
                    <div class="sb-zoom" data-zoom>
                        <img src="<?= e(url($images[0]['path'])) ?>" alt="<?= e($images[0]['alt'] ?: $name) ?>" id="pdMainImg" fetchpriority="high">
                    </div>
                    <?php if (count($images) > 1): ?>
                        <button type="button" class="sb-gal-nav prev" data-gallery-step="-1" aria-label="<?= e(__('previous')) ?>"><i class="bi bi-chevron-left"></i></button>
                        <button type="button" class="sb-gal-nav next" data-gallery-step="1" aria-label="<?= e(__('next')) ?>"><i class="bi bi-chevron-right"></i></button>
                        <span class="sb-gal-count" data-gallery-count><?= e(num(1)) ?>/<?= e(num(count($images))) ?></span>
                    <?php endif; ?>
                    <button type="button" class="sb-gal-full" data-gallery-open aria-label="<?= e(__('pg_full_view')) ?>" title="<?= e(__('pg_full_view')) ?>"><i class="bi bi-arrows-fullscreen"></i></button>
                <?php else: ?>
                    <i class="bi bi-capsule sb-gallery-ph"></i>
                <?php endif; ?>
            </div>
            <?php if (count($images) > 1): ?>
                <div class="sb-thumbs" role="list">
                    <?php foreach ($images as $i => $img): ?>
                        <button type="button" role="listitem" class="<?= $i === 0 ? 'active' : '' ?>" data-gallery-thumb="<?= e(url($img['path'])) ?>" data-alt="<?= e($img['alt'] ?: $name) ?>" aria-label="<?= e(__('image')) ?> <?= e(num($i + 1)) ?>"<?= $i === 0 ? ' aria-current="true"' : '' ?>>
                            <img src="<?= e(url($img['path'])) ?>" alt="" loading="lazy">
                        </button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <?php if ($images): ?>
                <dialog class="sb-lightbox" data-lightbox aria-label="<?= e($name) ?>">
                    <button type="button" class="sb-lb-close" data-lightbox-close aria-label="<?= e(__('close')) ?>"><i class="bi bi-x-lg"></i></button>
                    <?php if (count($images) > 1): ?>
                        <button type="button" class="sb-gal-nav prev" data-gallery-step="-1" aria-label="<?= e(__('previous')) ?>"><i class="bi bi-chevron-left"></i></button>
                        <button type="button" class="sb-gal-nav next" data-gallery-step="1" aria-label="<?= e(__('next')) ?>"><i class="bi bi-chevron-right"></i></button>
                    <?php endif; ?>
                    <img src="" alt="" data-lightbox-img>
                </dialog>
            <?php endif; ?>
        </div>

        <!-- Buy box -->
        <div class="sb-pd-info">
            <h1><?= e($name) ?></h1>
            <?php if ($p['generic_name']): ?>
                <p class="sb-pd-generic">
                    <a href="<?= e(url('products?q=' . rawurlencode($p['generic_name']))) ?>"><?= e($p['generic_name']) ?></a>
                    <?php if ($p['strength']): ?><span class="sb-pd-strength"><?= e($p['strength']) ?></span><?php endif; ?>
                </p>
            <?php endif; ?>
            <p class="sb-pd-meta">
                <?php if ($p['dosage_form']): ?><span><i class="bi bi-capsule"></i> <?= e($p['dosage_form']) ?></span><?php endif; ?>
                <?php if ($p['pack_size']): ?><span><i class="bi bi-box"></i> <?= e($p['pack_size']) ?></span><?php endif; ?>
                <?php if ($brand !== ''): ?><span><i class="bi bi-award"></i> <a href="<?= e(url('brand/' . rawurlencode($p['brand_slug']))) ?>"><?= e($brand) ?></a></span><?php endif; ?>
                <?php if ((int) $p['requires_prescription']): ?><span class="sb-rx"><i class="bi bi-file-medical"></i> <?= e(__('rx_required')) ?></span><?php endif; ?>
            </p>
            <a href="#reviews" class="sb-pd-rating">
                <span class="sb-stars"><?= $stars($avg) ?></span>
                <?php if ((int) $p['rating_count'] > 0): ?>
                    <b><?= e(num(number_format($avg, 1))) ?></b> <span class="text-muted">(<?= e(__('n_reviews', ['n' => num($p['rating_count'])])) ?>)</span>
                <?php else: ?>
                    <span class="text-muted"><?= e(__('no_reviews_yet')) ?></span>
                    <span class="sb-pd-write"><i class="bi bi-pencil-square"></i> <?= e(__('write_review')) ?></span>
                <?php endif; ?>
            </a>

            <div class="sb-pd-price">
                <b data-pd-price><?= e(money($pricing['price'])) ?></b>
                <s data-pd-mrp <?= $pricing['off'] > 0 ? '' : 'hidden' ?>><?= e(money($pricing['mrp'])) ?></s>
                <span class="sb-save" data-pd-save <?= $pricing['off'] > 0 ? '' : 'hidden' ?>><?= e(__('you_save', ['amount' => money($pricing['mrp'] - $pricing['price'])])) ?></span>
            </div>

            <?php if ($flash): ?>
                <div class="sb-pd-flash">
                    <span><i class="bi bi-lightning-charge-fill"></i> <?= e(__('flash_sale')) ?></span>
                    <span class="sb-countdown sb-countdown-sm" data-countdown="<?= e(date('c', strtotime($flash['ends_at']))) ?>">
                        <span class="lbl"><?= e(__('flash_ends_in')) ?></span><span data-cd-days hidden><b data-cd="d">0</b><?= e(__('days_short')) ?> </span><b data-cd="h">00</b>:<b data-cd="m">00</b>:<b data-cd="s">00</b>
                    </span>
                    <?php if (!empty($flash['per_order'])): ?><small><?= e(__('flash_max_per_order', ['n' => num($flash['per_order'])])) ?></small><?php endif; ?>
                </div>
            <?php endif; ?>
            <?php if (!empty($pricing['offer'])): $po = $pricing['offer']; ?>
                <div class="sb-pd-offer">
                    <i class="bi bi-tag-fill"></i>
                    <span><b><?= e(Promo::label($po)) ?></b> · <?= e(Promo::title($po)) ?><?php if ($po['ends_at']): ?> <small class="text-muted">(<?= e(__('offer_until', ['date' => dt($po['ends_at'], 'd M, h:i A')])) ?>)</small><?php endif; ?></span>
                </div>
            <?php endif; ?>
            <?php if ($shipOffer = Promo::freeShipFor($p)): ?>
                <div class="sb-pd-offer ship">
                    <i class="bi bi-truck"></i>
                    <span><b><?= e(Promo::label($shipOffer)) ?></b> · <?= e(Promo::title($shipOffer)) ?><?php if ($shipOffer['ends_at']): ?> <small class="text-muted">(<?= e(__('offer_until', ['date' => dt($shipOffer['ends_at'], 'd M, h:i A')])) ?>)</small><?php endif; ?></span>
                </div>
            <?php endif; ?>
            <?php if (empty($pricing['offer']) && !empty($pricing['bogo'])): $pb = $pricing['bogo']; ?>
                <div class="sb-pd-offer bogo">
                    <i class="bi bi-gift-fill"></i>
                    <span><b><?= e(Promo::label($pb)) ?></b> · <?= e(__('bogo_hint', ['n' => num((int) $pb['buy_qty'] + (int) $pb['get_qty']), 'get' => num((int) $pb['get_qty'])])) ?></span>
                </div>
            <?php endif; ?>

            <?php if ($variants):
                // Option groups (Size, Color ...) → one row of chips per group. Products without groups (or with a
                // variant that does not fit them) show their variant names as a single group.
                $isBn = lang() === 'bn';
                $og = Product::optionGroups($p['variant_options'] ?? null);
                $vOpts = [];
                foreach ($variants as $v) {
                    $o = $og ? Product::variantOptions($v['options'] ?? null, $og) : null;
                    if ($o === null) {
                        $og = [];
                        break;
                    }
                    $vOpts[(int) $v['id']] = $o;
                }
                if (!$og) {
                    $og = [['name_en' => __('variant'), 'name_bn' => '', 'style' => 'button', 'values' => array_map(static fn($v) => ['en' => 'v' . $v['id'], 'bn' => '', 'hex' => '', 'label' => tr($v['name_bn'], $v['name_en'])], $variants)]];
                    $vOpts = [];
                    foreach ($variants as $v) {
                        $vOpts[(int) $v['id']] = ['v' . $v['id']];
                    }
                }
                $sel = $vOpts[(int) $selected['id']] ?? [];
                $vData = [];
                foreach ($variants as $v) {
                    $vp = $v['pricing'];
                    [$vs, $vt] = $stock((int) $v['stock_qty']);
                    $vData[] = ['id' => (int) $v['id'], 'o' => $vOpts[(int) $v['id']], 'price' => money($vp['price']), 'mrp' => money($vp['mrp']),
                                'off' => $vp['off'] > 0 ? __('pct_off', ['n' => num($vp['off'])]) : '',
                                'save' => $vp['off'] > 0 ? __('you_save', ['amount' => money($vp['mrp'] - $vp['price'])]) : '',
                                'stock' => $vs, 'stockText' => $vt];
                }
                $valLabel = static fn(array $val) => $val['label'] ?? ($isBn && $val['bn'] !== '' ? $val['bn'] : $val['en']);
                ?>
                <div class="sb-vopts" data-vopts>
                    <script type="application/json" data-vopts-data><?= json_encode($vData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
                    <?php foreach ($og as $gi => $g): $gName = $isBn && $g['name_bn'] !== '' ? $g['name_bn'] : $g['name_en'];
                        $cur = '';
                        foreach ($g['values'] as $val) {
                            if ($val['en'] === ($sel[$gi] ?? null)) {
                                $cur = $valLabel($val);
                            }
                        } ?>
                        <div class="sb-vgroup" role="radiogroup" aria-label="<?= e($gName) ?>">
                            <div class="sb-vgroup-head"><span><?= e($gName) ?></span><b data-vgroup-current="<?= $gi ?>"><?= e($cur) ?></b></div>
                            <div class="sb-vchips">
                                <?php foreach ($g['values'] as $val): $on = $val['en'] === ($sel[$gi] ?? null); ?>
                                    <button type="button" class="sb-vchip<?= $g['style'] === 'color' ? ' is-color' : '' ?><?= $on ? ' is-on' : '' ?>" role="radio" aria-checked="<?= $on ? 'true' : 'false' ?>"
                                            data-vg="<?= $gi ?>" data-vv="<?= e($val['en']) ?>" data-vl="<?= e($valLabel($val)) ?>" title="<?= e($valLabel($val)) ?>">
                                        <?php if ($g['style'] === 'color'): ?><span class="sw" style="background:<?= e($val['hex'] ?: '#cccccc') ?>"></span><?php endif; ?>
                                        <span class="lbl"><?= e($valLabel($val)) ?></span>
                                    </button>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php // One row: stock on the left, the seller (shop picture or first letter + name, opens the shop) on the right
            $shopHref = $p['vendor_id'] && $p['vendor_slug'] ? url('seller/' . rawurlencode($p['vendor_slug'])) : url('products');
            $shopLogo = $p['vendor_id'] ? (string) ($p['vendor_logo'] ?? '') : (string) (setting('site_favicon', '') ?: setting('site_logo', '')); ?>
            <div class="sb-stock-row">
                <p class="sb-stock sb-stock-<?= e($stockState) ?>" data-pd-stock>
                    <i class="bi <?= $stockState === 'out' ? 'bi-x-circle' : ($stockState === 'low' ? 'bi-exclamation-triangle' : 'bi-check-circle') ?>"></i>
                    <span><?= e($stockText) ?></span>
                </p>
                <a class="sb-seller" href="<?= e($shopHref) ?>" title="<?= e(__('visit_store')) ?>">
                    <span class="sb-seller-head"><i class="bi bi-shop"></i> <?= e(__('sold_by')) ?></span>
                    <?php if ($shopLogo !== ''): ?>
                        <img class="sb-seller-logo" src="<?= e(url($shopLogo)) ?>" alt="" loading="lazy">
                    <?php else: ?>
                        <span class="sb-seller-logo is-letter"><?= e(mb_strtoupper(mb_substr($seller, 0, 1))) ?></span>
                    <?php endif; ?>
                    <b><?= e($seller) ?></b>
                    <?php if (!$p['vendor_id']): ?><i class="bi bi-patch-check-fill sb-seller-ok" title="<?= e(__('feat_genuine')) ?>"></i><?php endif; ?>
                    <i class="bi bi-chevron-right sb-seller-go"></i>
                </a>
            </div>

            <form method="post" action="<?= e(url('cart/add')) ?>" class="sb-buy" id="buyForm" data-add-form>
                <?= csrf_field() ?>
                <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
                <input type="hidden" name="variant_id" value="<?= (int) ($selected['id'] ?? 0) ?>" data-variant-input>
                <div class="sb-qty" data-qty>
                    <button type="button" data-qty-step="-1" aria-label="−">−</button>
                    <input type="number" name="qty" value="<?= $minQty ?>" min="<?= $minQty ?>" max="<?= $maxQty ?>" aria-label="<?= e(__('quantity')) ?>" inputmode="numeric">
                    <button type="button" data-qty-step="1" aria-label="+">+</button>
                </div>
                <button class="btn btn-primary sb-buy-btn" data-buy-btn <?= $stockState === 'out' ? 'disabled' : '' ?>><i class="bi bi-cart-plus"></i> <?= e(__('add_to_cart')) ?></button>
                <button class="btn btn-outline-primary sb-buy-btn" name="buy_now" value="1" data-buy-btn <?= $stockState === 'out' ? 'disabled' : '' ?>><i class="bi bi-lightning"></i> <?= e(__('buy_now')) ?></button>
            </form>
            <?php if ((int) $p['requires_prescription']): ?>
                <p class="small sb-rx-note mt-2 mb-0"><i class="bi bi-file-medical"></i> <?= e(__('rx_note')) ?>
                    <a href="<?= e(url('prescription')) ?>" class="fw-semibold ms-1"><?= e(__('rx_order_short')) ?> →</a></p>
            <?php endif; ?>

            <div class="sb-feat">
                <div><i class="bi bi-patch-check"></i> <?= e(__('feat_genuine')) ?></div>
                <div><i class="bi bi-truck"></i> <?= e(__('feat_delivery')) ?></div>
                <?php if (setting('cod_enabled', true)): ?>
                    <?php if ((int) ($p['cod_available'] ?? 1)): ?>
                        <div><i class="bi bi-cash-coin"></i> <?= e(__('feat_cod_yes')) ?></div>
                    <?php else: ?>
                        <div class="text-warning-emphasis"><i class="bi bi-credit-card"></i> <?= e(__('feat_cod_no')) ?></div>
                    <?php endif; ?>
                <?php endif; ?>
                <div><i class="bi bi-arrow-counterclockwise"></i> <?= e(__('feat_return', ['n' => num((int) setting('return_window_days', 7))])) ?></div>
            </div>
        </div>
    </div>
</div>

<?= ProductPageInfo::render('top') ?>
<?php if ($info): ?>
    <div class="sb-block sb-info">
        <?php if (count($info) > 1): ?>
            <nav class="sb-info-nav">
                <?php foreach ($info as $key => [$label]): ?><a href="#pd-<?= e($key) ?>"><?= e($label) ?></a><?php endforeach; ?>
            </nav>
        <?php endif; ?>
        <?php foreach ($info as $key => [$label, $text]): ?>
            <section id="pd-<?= e($key) ?>">
                <h2><?= e($label) ?></h2>
                <?php if ($key === 'sourcing'): ?>
                    <?php if ($srcName !== '' || $srcNote !== ''): ?>
                        <dl class="sb-srcg">
                            <?php if ($srcName !== ''): ?><dt><i class="bi bi-building"></i> <?= e(__('srcg_from')) ?></dt><dd><?= e($srcName) ?></dd><?php endif; ?>
                            <?php if ($srcNote !== ''): ?><dt><i class="bi bi-info-circle"></i> <?= e(__('srcg_note')) ?></dt><dd><?= $linkify($srcNote) ?></dd><?php endif; ?>
                        </dl>
                    <?php endif; ?>
                    <?php if ($srcText !== ''): ?><div class="sb-text"><?= $linkify($srcText) ?></div><?php endif; ?>
                <?php elseif ($key === 'specs'): ?>
                    <table class="sb-specs">
                        <?php foreach ($specs as [$sl, $sv]): ?><tr><th scope="row"><?= e($sl) ?></th><td><?= e($sv) ?></td></tr><?php endforeach; ?>
                    </table>
                <?php else: ?>
                    <div class="sb-text"><?= nl2br(e($text)) ?></div>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?= ProductPageInfo::render('bottom') ?>
<?php if ($alternatives): ?>
    <section class="sb-block">
        <div class="sb-sec-head">
            <h2><?= e(__('alternatives')) ?></h2>
            <a href="<?= e(url('products?q=' . rawurlencode($p['generic_name']))) ?>"><?= e(__('view_all')) ?> <i class="bi bi-arrow-right"></i></a>
        </div>
        <div class="sb-row"><?= $cardRow($alternatives) ?></div>
    </section>
<?php endif; ?>

<!-- Reviews -->
<section class="sb-block" id="reviews">
    <div class="sb-sec-head"><h2><?= e(__('reviews')) ?></h2></div>
    <div class="sb-reviews">
        <div class="sb-review-summary">
            <div class="sb-review-avg">
                <b><?= e(num(number_format($avg, 1))) ?></b>
                <span class="sb-stars"><?= $stars($avg) ?></span>
                <span class="small text-muted"><?= e(__('n_reviews', ['n' => num($reviewTotal)])) ?></span>
            </div>
            <div class="sb-review-bars">
                <?php foreach ($breakdown as $star => $n): $pct = $reviewTotal ? (int) round($n / $reviewTotal * 100) : 0; ?>
                    <div><span><?= e(num($star)) ?> <i class="bi bi-star-fill"></i></span><div class="sb-bar"><div style="width: <?= $pct ?>%"></div></div><span><?= e(num($n)) ?></span></div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="sb-review-list">
            <?php $rvGuest = Auth::type() !== 'customer'; ?>
                <?php if ($myReview): ?>
                    <div class="alert alert-light border small mb-3">
                        <i class="bi bi-check2-circle text-success"></i>
                        <?= e(__($myReview['status'] === 'approved' ? 'review_yours' : 'review_yours_pending')) ?>
                    </div>
                <?php else: ?>
                    <form method="post" action="<?= e(url('product/' . (int) $p['id'] . '/review')) ?>" class="sb-review-form" id="writeReview" novalidate>
                        <?= csrf_field() ?>
                        <h3 class="h6"><i class="bi bi-pencil-square"></i> <?= e(__('write_review')) ?></h3>
                        <?php if ($rvGuest): ?>
                            <p class="small text-muted mb-2"><?= e(__('rv_guest_intro')) ?></p>
                            <div class="row g-2 mb-2">
                                <div class="col-sm-6">
                                    <label class="form-label" for="rvName"><?= e(__('rv_your_name')) ?> *</label>
                                    <input class="form-control<?= isset($errors['guest_name']) ? ' is-invalid' : '' ?>" id="rvName" name="guest_name" maxlength="120" autocomplete="name" value="<?= e(old('guest_name')) ?>" required>
                                    <?= $err('guest_name') ?>
                                </div>
                                <div class="col-sm-6">
                                    <label class="form-label" for="rvPhone"><?= e(__('phone')) ?> *</label>
                                    <input class="form-control<?= isset($errors['guest_phone']) ? ' is-invalid' : '' ?>" id="rvPhone" name="guest_phone" type="tel" inputmode="numeric" maxlength="16" placeholder="01XXXXXXXXX" autocomplete="tel" value="<?= e(old('guest_phone')) ?>" required>
                                    <?= $err('guest_phone') ?>
                                    <div class="form-text"><?= e(__('rv_phone_private')) ?></div>
                                </div>
                            </div>
                            <div class="sb-hp" aria-hidden="true"><label>Website <input name="website" tabindex="-1" autocomplete="off"></label></div>
                        <?php endif; ?>
                        <fieldset class="mb-2">
                            <legend class="form-label mb-0"><?= e(__('your_rating')) ?> *</legend>
                            <div class="sb-star-input">
                                <?php for ($i = 5; $i >= 1; $i--): ?>
                                    <input type="radio" name="rating" value="<?= $i ?>" id="rate<?= $i ?>" <?= old('rating') === (string) $i ? 'checked' : '' ?> required>
                                    <label for="rate<?= $i ?>" title="<?= e(num($i)) ?>"><i class="bi bi-star-fill"></i><span class="visually-hidden"><?= e(num($i)) ?></span></label>
                                <?php endfor; ?>
                            </div>
                            <?= $err('rating') ?>
                        </fieldset>
                        <div class="mb-2">
                            <label class="form-label" for="rvTitle"><?= e(__('review_title')) ?></label>
                            <input class="form-control<?= isset($errors['title']) ? ' is-invalid' : '' ?>" id="rvTitle" name="title" maxlength="200" value="<?= e(old('title')) ?>">
                            <?= $err('title') ?>
                        </div>
                        <div class="mb-2">
                            <label class="form-label" for="rvComment"><?= e($rvGuest ? __('rv_your_review') . ' *' : __('review_comment')) ?></label>
                            <textarea class="form-control<?= isset($errors['comment']) ? ' is-invalid' : '' ?>" id="rvComment" name="comment" rows="3" maxlength="2000"><?= e(old('comment')) ?></textarea>
                            <?= $err('comment') ?>
                        </div>
                        <?php if ($rvGuest): ?>
                            <div class="sb-rv-acc mb-2">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="make_account" value="1" id="rvAcc" <?= old('make_account') ? 'checked' : '' ?>>
                                    <label class="form-check-label fw-semibold" for="rvAcc"><?= e(__('rv_make_account')) ?></label>
                                    <div class="form-text mt-0"><?= e(__('rv_make_account_why')) ?></div>
                                </div>
                                <div class="sb-rv-pass mt-2">
                                    <label class="form-label" for="rvPass"><?= e(__('rv_choose_password')) ?> *</label>
                                    <input class="form-control<?= isset($errors['password']) ? ' is-invalid' : '' ?>" id="rvPass" name="password" type="password" minlength="8" maxlength="72" autocomplete="new-password">
                                    <?= $err('password') ?>
                                    <div class="form-text"><?= e(__('rv_password_help')) ?></div>
                                </div>
                                <div class="small mt-1"><?= e(__('rv_have_account')) ?> <a href="<?= e(url('login')) ?>"><?= e(__('login')) ?></a></div>
                            </div>
                        <?php endif; ?>
                        <button class="btn btn-primary btn-sm"><i class="bi bi-send"></i> <?= e(__('submit_review')) ?></button>
                        <span class="small text-muted ms-2"><?= e(__('rv_checked_note')) ?></span>
                    </form>
                <?php endif; ?>

            <?php if (!$reviews): ?>
                <p class="text-muted small mb-0"><?= e(__('no_reviews_yet')) ?></p>
            <?php endif; ?>
            <?php foreach ($reviews as $r): ?>
                <article class="sb-review">
                    <div class="d-flex justify-content-between gap-2 flex-wrap">
                        <span class="sb-stars"><?= $stars((float) $r['rating']) ?></span>
                        <span class="small text-muted"><?= e(dt($r['created_at'], 'd M Y')) ?></span>
                    </div>
                    <?php if ($r['title']): ?><h3 class="h6 mt-1 mb-1"><?= e($r['title']) ?></h3><?php endif; ?>
                    <?php if ($r['comment']): ?><p class="mb-1"><?= nl2br(e($r['comment'])) ?></p><?php endif; ?>
                    <div class="small text-muted">
                        <?= e(mb_substr($r['user_name'], 0, 1) . str_repeat('*', 3)) ?>
                        <?php if ((int) $r['is_verified_purchase']): ?><span class="sb-verified"><i class="bi bi-patch-check-fill"></i> <?= e(__('verified_purchase')) ?></span><?php endif; ?>
                    </div>
                    <?php if ($r['vendor_reply']): ?>
                        <div class="sb-reply"><b><?= e(__('seller_reply')) ?>:</b> <?= nl2br(e($r['vendor_reply'])) ?></div>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>

            <?php if ($reviewPages > 1): ?>
                <nav class="d-flex gap-2 justify-content-center mt-3" aria-label="<?= e(__('reviews')) ?>">
                    <?php if ($reviewPage > 1): ?><a class="btn btn-outline-secondary btn-sm" href="<?= e($link . '?rpage=' . ($reviewPage - 1) . '#reviews') ?>">&laquo; <?= e(__('previous')) ?></a><?php endif; ?>
                    <span class="small align-self-center text-muted"><?= e(num($reviewPage)) ?> / <?= e(num($reviewPages)) ?></span>
                    <?php if ($reviewPage < $reviewPages): ?><a class="btn btn-outline-secondary btn-sm" href="<?= e($link . '?rpage=' . ($reviewPage + 1) . '#reviews') ?>"><?= e(__('next')) ?> &raquo;</a><?php endif; ?>
                </nav>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php if ($related): ?>
    <section class="sb-block">
        <div class="sb-sec-head">
            <h2><?= e(__('related_products')) ?></h2>
            <?php if ($crumbs): ?><a href="<?= e(url('category/' . rawurlencode(end($crumbs)['slug']))) ?>"><?= e(__('view_all')) ?> <i class="bi bi-arrow-right"></i></a><?php endif; ?>
        </div>
        <div class="sb-row"><?= $cardRow($related) ?></div>
    </section>
<?php endif; ?>
