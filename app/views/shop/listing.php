<?php
/**
 * Product listing (all / search / category / brand / seller).
 * Vars: $heading, $ctx, $f, $q, $sort, $products, $pager, $brandFacet, $vendorFacet, $priceRange, $catNav, $crumbs, $wished
 */
$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$ctxType = $ctx['type'] ?? null;
$query = $_GET;
unset($query['page'], $query['lang']);

/** Current URL with some parameters changed (null = remove). */
$link = static function (array $changes, ?string $base = null) use ($path, $query): string {
    $qs = $query;
    foreach ($changes as $k => $v) {
        if ($v === null) {
            unset($qs[$k]);
        } else {
            $qs[$k] = $v;
        }
    }
    $s = http_build_query($qs);
    return ($base ?? $path) . ($s !== '' ? '?' . $s : '');
};
/** Category link keeps search, price, stock and sort; drops brand/seller (they depend on the category). */
$catLink = static function (?array $c) use ($link): string {
    return $link(['brand' => null, 'seller' => null], $c ? url('category/' . rawurlencode($c['slug'])) : url('products'));
};
$sortLabels = [
    'relevance'  => __('sort_relevance'),
    'popular'    => __('popular'),
    'newest'     => __('sort_newest'),
    'price_asc'  => __('sort_price_asc'),
    'price_desc' => __('sort_price_desc'),
    'discount'   => __('sort_discount'),
    'rating'     => __('sort_rating'),
];
if ($q === '') {
    unset($sortLabels['relevance']);
}

// Active filter chips
$chips = [];
if ($q !== '' && $ctxType !== null) {
    $chips[] = ['"' . $q . '"', $link(['q' => null])];
}
foreach ($brandFacet as $b) {
    if (in_array((int) $b['id'], $f['brand_ids'], true) && $ctxType !== 'brand') {
        $rest = array_values(array_diff($f['brand_ids'], [(int) $b['id']]));
        $chips[] = [Brand::label($b), $link(['brand' => $rest ?: null])];
    }
}
foreach ($vendorFacet as $v) {
    if (in_array((int) $v['id'], $f['vendor_ids'], true) && $ctxType !== 'seller') {
        $rest = array_values(array_diff($f['vendor_ids'], [(int) $v['id']]));
        $chips[] = [(int) $v['id'] === 0 ? __('app_name') : Vendor::label($v), $link(['seller' => $rest ?: null])];
    }
}
if ($f['min_price'] !== '' || $f['max_price'] !== '') {
    $lo = $f['min_price'] !== '' ? money($f['min_price']) : '';
    $hi = $f['max_price'] !== '' ? money($f['max_price']) : '';
    $label = $lo !== '' && $hi !== '' ? $lo . ' – ' . $hi : ($hi !== '' ? __('price_under', ['n' => $hi]) : __('price_over', ['n' => $lo]));
    $chips[] = [$label, $link(['min' => null, 'max' => null, 'pr' => null])];
}
if (isset($f['rx'])) {
    $chips[] = [__($f['rx'] ? 'pb_o_rx_rx_only' : 'pb_o_rx_otc_only'), $link(['rx' => null])];
}
if (!empty($f['product_type'])) {
    $chips[] = [ProductType::label($f['product_type']), $link(['ptype' => null])];
}
if (!empty($f['discounted']) && $ctxType !== 'section' && ($tab ?? '') !== 'offers') {
    $chips[] = [__('on_sale_only'), $link(['deal' => null])];
}
if ($f['min_off'] !== '') {
    $chips[] = [__('pct_and_above', ['n' => num($f['min_off'])]), $link(['off' => null])];
}
foreach ($catFacet ?? [] as $c) {
    if (in_array((int) $c['id'], $f['pick_category_ids'], true)) {
        $rest = array_values(array_diff($f['pick_category_ids'], [(int) $c['id']]));
        $chips[] = [Category::label($c), $link(['cat' => $rest ?: null])];
    }
}
foreach ($f['forms'] as $fm) {
    $rest = array_values(array_diff($f['forms'], [$fm]));
    $chips[] = [$fm, $link(['form' => $rest ?: null])];
}
$hasFilters = (bool) $chips;
// "Clear all" keeps the search words, the sort and the page's own scope (category / brand / section)
$clearAll = $path . '?' . http_build_query(array_filter(['q' => $q !== '' ? $q : null, 'sort' => $query['sort'] ?? null]));
$clearAll = rtrim($clearAll, '?');
if ($f['in_stock']) {
    $chips[] = [__('in_stock_only'), $link(['in_stock' => null])];
}
?>
<nav class="sb-crumbs" aria-label="breadcrumb">
    <a href="<?= e(url('/')) ?>"><?= e(__('home')) ?></a>
    <?php if ($ctxType === 'section'): ?>
        › <a href="<?= e(url('store')) ?>"><?= e(__('store')) ?></a> › <span aria-current="page"><?= e($heading) ?></span>
    <?php elseif ($ctxType === 'category'): ?>
        <?php foreach ($crumbs as $i => $c): ?>
            › <?php if ($i < count($crumbs) - 1): ?><a href="<?= e($catLink($c)) ?>"><?= e(Category::label($c)) ?></a><?php else: ?><span><?= e(Category::label($c)) ?></span><?php endif; ?>
        <?php endforeach; ?>
    <?php else: ?>
        › <a href="<?= e(url('products')) ?>"><?= e(__('shop_all_products')) ?></a>
        <?php if ($ctxType || $q !== ''): ?> › <span><?= e($heading) ?></span><?php endif; ?>
    <?php endif; ?>
</nav>

<?php if ($ctxType === 'brand' || $ctxType === 'seller'): $r = $ctx['row']; $logo = $r['logo'] ?? null; ?>
    <div class="sb-block sb-ctx-head">
        <?php if ($logo): ?><img src="<?= e(url($logo)) ?>" alt="" class="sb-ctx-logo"><?php else: ?><span class="sb-ctx-logo sb-brand-initial"><?= e(mb_substr($heading, 0, 1)) ?></span><?php endif; ?>
        <div class="min-w-0">
            <h1 class="h5 mb-1"><?= e($heading) ?></h1>
            <?php if (!empty($r['description'])): ?><p class="text-muted small mb-0 text-truncate-2"><?= e($r['description']) ?></p><?php endif; ?>
            <?php if ($ctxType === 'brand' && !empty($r['country'])): ?><span class="small text-muted"><i class="bi bi-globe2"></i> <?= e($r['country']) ?></span><?php endif; ?>
        </div>
    </div>
<?php endif; ?>
<?php if (!empty($tabs)):
    $tabIcons = ['all' => 'bi-grid', 'offers' => 'bi-percent', 'recent' => 'bi-clock-history', 'top' => 'bi-fire', 'ordered' => 'bi-bag-check']; ?>
    <nav class="sb-seller-tabs" aria-label="<?= e(__('seller_tabs')) ?>">
        <?php foreach ($tabs as $k => $n): ?>
            <a href="<?= e($link(['tab' => $k === 'all' ? null : $k, 'sort' => null])) ?>" class="<?= $tab === $k ? 'on' : '' ?>"<?= $tab === $k ? ' aria-current="page"' : '' ?>>
                <i class="bi <?= $tabIcons[$k] ?>" aria-hidden="true"></i> <?= e(__('seller_tab_' . $k)) ?> <small><?= e(num($n)) ?></small>
            </a>
        <?php endforeach; ?>
    </nav>
<?php endif; ?>

<?php if ($ctxType === 'section'): ?>
    <!-- Single section view: heading, removable section chip (back to all sections), sub-category chips -->
    <div class="sb-block sb-sec-view">
        <div class="d-flex align-items-center flex-wrap gap-2">
            <h1 class="h4 mb-0"><?= e($heading) ?></h1>
            <span class="text-muted small">(<?= e(__('n_products', ['n' => num($pager->total)])) ?>)</span>
            <a href="<?= e(url('store')) ?>" class="sb-sec-chip ms-sm-auto" title="<?= e(__('back_to_store')) ?>" aria-label="<?= e(__('remove_section', ['name' => $heading])) ?>"><?= e($heading) ?> <i class="bi bi-x-lg"></i></a>
        </div>
        <?php if (!empty($subCats)):
            $picked = $f['pick_category_ids']; ?>
            <div class="sb-subcats" role="list">
                <a href="<?= e($link(['cat' => null])) ?>" class="<?= $picked ? '' : 'on' ?>" role="listitem"><?= e(__('all')) ?></a>
                <?php foreach ($subCats as $sc):
                    $on = $picked && !array_diff($picked, $sc['ids']) && !array_diff($sc['ids'], $picked); ?>
                    <a href="<?= e($link(['cat' => $sc['ids']])) ?>" class="<?= $on ? 'on' : '' ?>" role="listitem"><?= e(Category::label($sc)) ?> <small><?= e(num($sc['n'])) ?></small></a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?= View::partial('shop/_banners', ['banners' => $topBanners ?? []]) ?>

<div class="sb-shop">
    <!-- Filters: inline on large screens, slide-in panel on phones -->
    <aside class="offcanvas-lg offcanvas-start sb-side" tabindex="-1" id="sbFilters" aria-labelledby="sbFiltersLabel">
        <div class="offcanvas-header border-bottom">
            <h2 class="offcanvas-title h6 mb-0" id="sbFiltersLabel"><i class="bi bi-funnel"></i> <?= e(__('filter')) ?></h2>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#sbFilters" aria-label="Close"></button>
        </div>
        <div class="offcanvas-body d-block">
            <form method="get" action="<?= e($path) ?>" id="filterForm">
                <?php if ($q !== ''): ?><input type="hidden" name="q" value="<?= e($q) ?>"><?php endif; ?>
                <input type="hidden" name="sort" value="<?= e($sort) ?>">
                <?php if (!empty($tab) && $tab !== 'all'): ?><input type="hidden" name="tab" value="<?= e($tab) ?>"><?php endif; ?>
                <?php if (isset($f['rx'])): ?><input type="hidden" name="rx" value="<?= (int) $f['rx'] ?>"><?php endif; ?>
                <?php if (!empty($f['product_type'])): ?><input type="hidden" name="ptype" value="<?= e($f['product_type']) ?>"><?php endif; ?>
                <div class="sb-fhead">
                    <b><?= e(__('filters')) ?></b>
                    <?php if ($hasFilters): ?><a href="<?= e($clearAll) ?>" class="sb-fclear-all"><?= e(__('clear_all')) ?></a><?php endif; ?>
                </div>

                <?php if (!in_array($ctxType, ['brand', 'seller', 'section'], true) && !empty($catNav['tree'])):
                    $tree = $catNav['tree'];
                    $curId = (int) ($catNav['current']['id'] ?? 0);
                    // Category → Subcategory → Child: every level expands/collapses; the path to the current one starts open
                    $renderNodes = static function (int $parent, int $depth) use (&$renderNodes, $tree, $curId, $catLink): string {
                        $html = '';
                        foreach ($tree['kids'][$parent] ?? [] as $c) {
                            $id = (int) $c['id'];
                            $hasKids = !empty($tree['kids'][$id]) && $depth < 4;
                            $open = $hasKids && in_array($id, $tree['open'], true);
                            $n = (int) ($tree['total'][$id] ?? 0);
                            $isCur = $id === $curId;
                            $isPath = !$isCur && in_array($id, $tree['open'], true);
                            $empty = $n === 0 && !$isCur && !$isPath; // no products: hidden until "Show all"
                            $html .= '<li class="sb-ct-node' . ($open ? ' open' : '') . ($empty ? ' is-empty' : '') . '">'
                                . '<div class="sb-ct-row d' . $depth . ($isCur ? ' on' : '') . ($isPath ? ' path' : '') . '">'
                                . '<a href="' . e($catLink($c)) . '"' . ($isCur ? ' aria-current="page"' : '') . '>'
                                . ($depth === 0 ? '<i class="bi ' . e($c['icon'] ?: 'bi-grid') . ' sb-ct-ico"></i>' : '<i class="bi bi-chevron-right sb-ct-arrow"></i>')
                                . '<span class="sb-ct-name">' . e(Category::label($c)) . '</span>'
                                . ($n > 0 ? '<span class="sb-ct-n">' . e(num($n)) . '</span>' : '')
                                . '</a>';
                            if ($hasKids) {
                                $html .= '<button type="button" class="sb-ct-tog" data-ct-toggle aria-expanded="' . ($open ? 'true' : 'false') . '" aria-controls="ct' . $id . '" aria-label="' . e(__('ct_show_sub', ['name' => Category::label($c)])) . '"><i class="bi bi-chevron-down"></i></button>';
                            }
                            $html .= '</div>';
                            if ($hasKids) {
                                $html .= '<div class="sb-ct-kids" id="ct' . $id . '"><ul>' . $renderNodes($id, $depth + 1) . '</ul></div>';
                            }
                            $html .= '</li>';
                        }
                        return $html;
                    }; ?>
                    <div class="sb-filter sb-ct">
                        <h3><?= e(__('browse_categories')) ?></h3>
                        <ul class="sb-ct-root">
                            <li class="sb-ct-node"><div class="sb-ct-row d0<?= $curId ? '' : ' on' ?>"><a href="<?= e($catLink(null)) ?>"<?= $curId ? '' : ' aria-current="page"' ?>><i class="bi bi-grid-3x3-gap sb-ct-ico"></i><span class="sb-ct-name"><?= e(__('all_categories')) ?></span></a></div></li>
                            <?= $renderNodes(0, 0) ?>
                        </ul>
                        <?php $emptyTop = count(array_filter($tree['kids'][0] ?? [], static fn($c) => (int) ($tree['total'][(int) $c['id']] ?? 0) === 0 && !in_array((int) $c['id'], $tree['open'], true)));
                        if ($emptyTop > 0): ?>
                            <button type="button" class="sb-ct-more" data-ct-more aria-expanded="false">
                                <span><?= e(__('ct_show_all', ['n' => num($emptyTop)])) ?></span><span hidden><?= e(__('ct_show_less')) ?></span> <i class="bi bi-chevron-down"></i>
                            </button>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <!-- Price: ranges + min / max -->
                <div class="sb-filter sb-fgroup">
                    <div class="sb-fgroup-head"><h3><?= e(__('price')) ?></h3>
                        <?php if ($f['min_price'] !== '' || $f['max_price'] !== ''): ?><a href="<?= e($link(['min' => null, 'max' => null, 'pr' => null])) ?>"><?= e(__('clear')) ?></a><?php endif; ?></div>
                    <?php foreach (ShopController::PRICE_STEPS as [$lo, $hi]):
                        $val = $lo . '-' . ($hi ?? '');
                        $on = (float) ($f['min_price'] === '' ? 0 : $f['min_price']) === (float) $lo && ($hi === null ? $f['max_price'] === '' : $f['max_price'] !== '' && (float) $f['max_price'] === (float) $hi)
                            && ($f['min_price'] !== '' || $f['max_price'] !== '');
                        $label = $lo === 0 ? __('price_under', ['n' => money($hi)]) : ($hi === null ? __('price_over', ['n' => money($lo)]) : money($lo) . ' – ' . money($hi)); ?>
                        <label class="sb-fopt"><input type="radio" name="pr" value="<?= e($val) ?>" <?= $on ? 'checked' : '' ?> data-f-auto data-f-price> <span><?= e($label) ?></span></label>
                    <?php endforeach; ?>
                    <div class="sb-fminmax">
                        <input class="form-control form-control-sm" type="number" name="min" min="0" step="1" inputmode="numeric"
                               value="<?= e($f['min_price'] !== '' ? (string) (float) $f['min_price'] : '') ?>" placeholder="<?= e(__('min')) ?>" aria-label="<?= e(__('min')) ?>" data-f-minmax>
                        <span><?= e(__('price_to')) ?></span>
                        <input class="form-control form-control-sm" type="number" name="max" min="0" step="1" inputmode="numeric"
                               value="<?= e($f['max_price'] !== '' ? (string) (float) $f['max_price'] : '') ?>" placeholder="<?= e(__('max')) ?>" aria-label="<?= e(__('max')) ?>" data-f-minmax>
                        <button class="sb-fgo" type="submit" aria-label="<?= e(__('apply')) ?>"><i class="bi bi-chevron-right"></i></button>
                    </div>
                    <label class="sb-fopt mt-1"><input type="checkbox" name="in_stock" value="1" <?= $f['in_stock'] ? 'checked' : '' ?> data-f-auto> <span><?= e(__('in_stock_only')) ?></span></label>
                </div>

                <!-- Discount range -->
                <div class="sb-filter sb-fgroup">
                    <div class="sb-fgroup-head"><h3><?= e(__('discount_range')) ?></h3>
                        <?php if ($f['min_off'] !== ''): ?><a href="<?= e($link(['off' => null])) ?>"><?= e(__('clear')) ?></a><?php endif; ?></div>
                    <?php if ($ctxType !== 'section'): ?>
                        <label class="sb-fopt"><input type="checkbox" name="deal" value="1" <?= !empty($f['discounted']) ? 'checked' : '' ?> data-f-auto> <span><?= e(__('on_sale_only')) ?></span></label>
                    <?php endif; ?>
                    <?php foreach (ShopController::DISCOUNT_STEPS as $pct): ?>
                        <label class="sb-fopt"><input type="radio" name="off" value="<?= $pct ?>" <?= $f['min_off'] === $pct ? 'checked' : '' ?> data-f-auto> <span><?= e(__('pct_and_above', ['n' => num($pct)])) ?></span></label>
                    <?php endforeach; ?>
                </div>

                <?php if (!empty($catFacet)): ?>
                    <!-- Category -->
                    <div class="sb-filter sb-fgroup">
                        <div class="sb-fgroup-head"><h3><?= e(__('category')) ?></h3>
                            <?php if ($f['pick_category_ids']): ?><a href="<?= e($link(['cat' => null])) ?>"><?= e(__('clear')) ?></a><?php endif; ?></div>
                        <div class="sb-fscroll">
                            <?php foreach ($catFacet as $c): $cid = (int) $c['id']; ?>
                                <label class="sb-fopt"><input type="checkbox" name="cat[]" value="<?= $cid ?>" <?= in_array($cid, $f['pick_category_ids'], true) ? 'checked' : '' ?> data-f-auto>
                                    <span class="flex-grow-1"><?= e(Category::label($c)) ?></span><small><?= e(num($c['n'])) ?></small></label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($brandFacet): ?>
                    <!-- Brands, with search -->
                    <div class="sb-filter sb-fgroup" data-f-searchable>
                        <div class="sb-fgroup-head"><h3><?= e(__('brands')) ?></h3>
                            <?php if ($f['brand_ids'] && $ctxType !== 'brand'): ?><a href="<?= e($link(['brand' => null])) ?>"><?= e(__('clear')) ?></a><?php endif; ?></div>
                        <?php if (count($brandFacet) > 6): ?><input type="search" class="form-control form-control-sm sb-fsearch" placeholder="<?= e(__('search_brands')) ?>" aria-label="<?= e(__('search_brands')) ?>" data-f-search><?php endif; ?>
                        <div class="sb-fscroll">
                            <?php foreach ($brandFacet as $b): $bid = (int) $b['id']; ?>
                                <label class="sb-fopt" data-f-item="<?= e(mb_strtolower($b['name'] . ' ' . ($b['name_bn'] ?? ''))) ?>"><input type="checkbox" name="brand[]" value="<?= $bid ?>" <?= in_array($bid, $f['brand_ids'], true) ? 'checked' : '' ?> data-f-auto>
                                    <span class="flex-grow-1"><?= e(Brand::label($b)) ?></span><small><?= e(num($b['n'])) ?></small></label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if (!empty($formFacet)): ?>
                    <!-- Product form, with search -->
                    <div class="sb-filter sb-fgroup" data-f-searchable>
                        <div class="sb-fgroup-head"><h3><?= e(__('product_form')) ?></h3>
                            <?php if ($f['forms']): ?><a href="<?= e($link(['form' => null])) ?>"><?= e(__('clear')) ?></a><?php endif; ?></div>
                        <?php if (count($formFacet) > 6): ?><input type="search" class="form-control form-control-sm sb-fsearch" placeholder="<?= e(__('search_form')) ?>" aria-label="<?= e(__('search_form')) ?>" data-f-search><?php endif; ?>
                        <div class="sb-fscroll">
                            <?php foreach ($formFacet as $fm): ?>
                                <label class="sb-fopt" data-f-item="<?= e(mb_strtolower($fm['form'])) ?>"><input type="checkbox" name="form[]" value="<?= e($fm['form']) ?>" <?= in_array($fm['form'], $f['forms'], true) ? 'checked' : '' ?> data-f-auto>
                                    <span class="flex-grow-1"><?= e($fm['form']) ?></span><small><?= e(num($fm['n'])) ?></small></label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($vendorFacet && (count($vendorFacet) > 1 || $f['vendor_ids'])): ?>
                    <!-- Seller -->
                    <div class="sb-filter sb-fgroup">
                        <div class="sb-fgroup-head"><h3><?= e(__('seller')) ?></h3>
                            <?php if ($f['vendor_ids'] && $ctxType !== 'seller'): ?><a href="<?= e($link(['seller' => null])) ?>"><?= e(__('clear')) ?></a><?php endif; ?></div>
                        <div class="sb-fscroll">
                            <?php foreach ($vendorFacet as $v): $vid = (int) $v['id']; ?>
                                <label class="sb-fopt"><input type="checkbox" name="seller[]" value="<?= $vid ?>" <?= in_array($vid, $f['vendor_ids'], true) ? 'checked' : '' ?> data-f-auto>
                                    <span class="flex-grow-1"><?= e($vid === 0 ? __('app_name') : Vendor::label($v)) ?></span><small><?= e(num($v['n'])) ?></small></label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="d-flex gap-2 sb-filter-actions">
                    <button class="btn btn-primary btn-sm flex-grow-1"><i class="bi bi-funnel"></i> <?= e(__('apply')) ?></button>
                    <a class="btn btn-outline-secondary btn-sm" href="<?= e($clearAll) ?>"><?= e(__('reset')) ?></a>
                </div>
            </form>
            <?= View::partial('shop/_banners', ['banners' => $sideBanners ?? [], 'class' => 'sb-side-banners d-none d-lg-grid']) ?>
        </div>
    </aside>

    <section class="sb-block mb-0 min-w-0">
        <div class="sb-toolbar">
            <div class="min-w-0">
                <?php if (!in_array($ctxType, ['brand', 'seller', 'section'], true)): ?><h1 class="h5 mb-0 text-truncate"><?= e($heading) ?></h1><?php endif; ?>
                <span class="text-muted small"><?= e(__('n_products_found', ['n' => num($pager->total)])) ?></span>
            </div>
            <div class="d-flex gap-2 align-items-center">
                <button class="btn btn-outline-primary btn-sm d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#sbFilters" aria-controls="sbFilters">
                    <i class="bi bi-list-nested"></i> <?= e(__('ct_categories_filters')) ?><?php if ($chips): ?> <span class="badge bg-primary"><?= e(num(count($chips))) ?></span><?php endif; ?>
                </button>
                <form method="get" action="<?= e($path) ?>" class="d-flex align-items-center gap-1">
                    <?php foreach ($query as $k => $v): if ($k === 'sort') { continue; } foreach ((array) $v as $vv): if (!is_scalar($vv)) { continue; } ?>
                        <input type="hidden" name="<?= e(is_array($v) ? $k . '[]' : $k) ?>" value="<?= e($vv) ?>">
                    <?php endforeach; endforeach; ?>
                    <label class="small text-muted d-none d-sm-inline" for="sortSel"><?= e(__('sort')) ?></label>
                    <select class="form-select form-select-sm" name="sort" id="sortSel" data-autosubmit>
                        <?php foreach ($sortLabels as $k => $label): ?>
                            <option value="<?= e($k) ?>" <?= $sort === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <noscript><button class="btn btn-sm btn-primary"><?= e(__('apply')) ?></button></noscript>
                </form>
            </div>
        </div>

        <?php if ($chips): ?>
            <div class="sb-active-filters">
                <?php foreach ($chips as [$label, $href]): ?>
                    <a href="<?= e($href) ?>" title="<?= e(__('remove')) ?>"><?= e($label) ?> <i class="bi bi-x"></i></a>
                <?php endforeach; ?>
                <a href="<?= e($path . ($q !== '' && $ctxType === null ? '?q=' . rawurlencode($q) : '')) ?>" class="clear"><?= e(__('clear_all')) ?></a>
            </div>
        <?php endif; ?>

        <?php if ($products): ?>
            <div class="sb-grid">
                <?php foreach ($products as $p): ?>
                    <?= View::partial('shop/_card', ['p' => $p, 'wished' => isset($wished[(int) $p['id']])]) ?>
                <?php endforeach; ?>
            </div>
            <div class="d-flex flex-column flex-sm-row justify-content-between align-items-center gap-2 mt-3">
                <span class="small text-muted"><?= e(__('showing', ['from' => num($pager->from()), 'to' => num($pager->to()), 'total' => num($pager->total)])) ?></span>
                <?= $pager->links() ?>
            </div>
        <?php else: ?>
            <div class="sb-empty">
                <i class="bi bi-search"></i>
                <p class="mb-1 fw-semibold"><?= e(__('no_products_found')) ?></p>
                <p class="small"><?= e(__('no_products_hint')) ?></p>
                <a class="btn btn-primary btn-sm" href="<?= e(url('products')) ?>"><?= e(__('shop_all_products')) ?></a>
            </div>
        <?php endif; ?>
    </section>
</div>
