<?php
declare(strict_types=1);

/**
 * Product query builder: turns the settings of a "Products" widget / section into a Storefront filter + sort.
 *
 *  source   what to start from: best_selling, todays_deals, offers, featured, newest, category, product_type, brand,
 *           store, source, flash, ids (picked by hand) or custom (only the filters below)
 *  filters  narrow it down: categories, brands, stores, product type, product source, prescription, price, regular price,
 *           discount, stock, featured / offer / new arrival / best selling, created date
 *  match    all = every filter must match (AND), any = at least one (OR)
 *  sort     auto (best for the source) or a Storefront sort
 *
 * Used by the visual page builder (PageLayout) and the older section builder (Section::productQuery).
 */
final class ProductQuery
{
    public const SOURCES = ['best_selling', 'todays_deals', 'offers', 'featured', 'newest', 'category', 'product_type',
                            'brand', 'store', 'source', 'flash', 'ids', 'custom'];
    /** old section sources → new ones */
    private const ALIASES = ['discounted' => 'todays_deals', 'popular' => 'best_selling', 'all' => 'custom'];
    public const SORTS = ['auto', 'popular', 'newest', 'price_asc', 'price_desc', 'discount', 'rating'];

    public static function source(array $set): string
    {
        $s = (string) ($set['source'] ?? 'featured');
        $s = self::ALIASES[$s] ?? $s;
        return in_array($s, self::SOURCES, true) ? $s : 'featured';
    }

    /** "1, 2 3" / [1,2] → [1, 2, 3] (positive ints, or 0 too when allowed). */
    public static function ints(mixed $v, bool $zero = false): array
    {
        $list = is_array($v) ? $v : preg_split('/[\s,]+/', (string) $v);
        $out = [];
        foreach ((array) $list as $x) {
            if (is_numeric($x) && ((int) $x > 0 || ($zero && (string) $x === '0'))) {
                $out[] = (int) $x;
            }
        }
        return array_values(array_unique($out));
    }

    /**
     * Settings → [Storefront filter, sort]. Filter null = nothing to show (e.g. no category chosen yet).
     */
    public static function filter(array $set): array
    {
        $f = [];
        $sort = 'popular';
        switch (self::source($set)) {
            case 'best_selling': $f['best_selling'] = 1; break;
            case 'todays_deals': $f['deal'] = 1; $sort = 'discount'; break;
            case 'offers': $f['in_offer'] = 1; $sort = 'discount'; break;
            case 'featured': $f['featured'] = 1; break;
            case 'newest': $sort = 'newest'; break;
            case 'flash':
                $sale = Storefront::activeFlashSale();
                if (!$sale) {
                    return [null, $sort];
                }
                $f['flash_sale'] = (int) $sale['id'];
                $sort = 'discount';
                break;
            case 'category':
                $id = (int) ($set['category'] ?? 0);
                if (!$id) {
                    return [null, $sort];
                }
                $f['category_ids'] = Category::descendantIds($id);
                break;
            case 'product_type':
                if (!ProductType::exists((string) ($set['product_type'] ?? ''))) {
                    return [null, $sort];
                }
                $f['product_type'] = $set['product_type'];
                break;
            case 'brand':
                if (!(int) ($set['brand'] ?? 0)) {
                    return [null, $sort];
                }
                $f['brand_ids'] = [(int) $set['brand']];
                break;
            case 'store':
                if (!isset($set['store']) || $set['store'] === '' || !is_numeric($set['store'])) {
                    return [null, $sort];
                }
                $f['vendor_ids'] = [(int) $set['store']]; // 0 = sold by SasthoBazar itself
                break;
            case 'source':
                if (!in_array($set['source_type'] ?? '', ['own', 'external'], true)) {
                    return [null, $sort];
                }
                $f['source_type'] = $set['source_type'];
                break;
            case 'ids':
                $ids = self::ints($set['ids'] ?? '');
                if (!$ids) {
                    return [null, $sort];
                }
                $f['ids'] = $ids;
                $sort = 'manual';
                break;
        }

        // filters: each one is a small filter, so they can be joined with AND or OR
        $conds = [];
        if ($cats = self::ints($set['in_categories'] ?? '')) {
            $conds[] = ['pick_category_ids' => $cats]; // with their sub-categories
        }
        if ($b = self::ints($set['in_brands'] ?? '')) {
            $conds[] = ['brand_ids' => $b];
        }
        if ($s = self::ints($set['in_stores'] ?? '', true)) {
            $conds[] = ['vendor_ids' => $s];
        }
        // product type filter ("product_type" in old sections, "f_type" in widgets where product_type is a source)
        $type = self::source($set) === 'product_type' ? '' : (string) ($set['f_type'] ?? $set['product_type'] ?? '');
        if (ProductType::exists($type)) {
            $conds[] = ['product_type' => $type];
        }
        if (self::source($set) !== 'source' && in_array($set['f_source'] ?? '', ['own', 'external'], true)) {
            $conds[] = ['source_type' => $set['f_source']];
        }
        if (in_array($set['rx'] ?? 'any', ['otc_only', 'rx_only'], true)) {
            $conds[] = ['rx' => $set['rx'] === 'rx_only' ? 1 : 0];
        }
        foreach (['min_price', 'max_price', 'min_mrp', 'max_mrp'] as $k) {
            if ((float) ($set[$k] ?? 0) > 0) {
                $conds[] = [$k => (float) $set[$k]];
            }
        }
        if ((int) ($set['min_discount'] ?? 0) > 0) {
            $conds[] = ['min_off' => (int) $set['min_discount']];
        }
        if (($set['stock'] ?? 'any') === 'in_stock') {
            $conds[] = ['in_stock' => true];
        }
        if (!empty($set['featured_only'])) {
            $conds[] = ['featured' => 1];
        }
        if (!empty($set['offer_only'])) {
            $conds[] = ['in_offer' => 1];
        }
        if ((int) ($set['new_days'] ?? 0) > 0) {
            $conds[] = ['new_days' => (int) $set['new_days']];
        }
        if (!empty($set['best_only'])) {
            $conds[] = ['best_selling' => 1];
        }
        $dates = [];
        foreach (['created_from', 'created_to'] as $k) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($set[$k] ?? ''))) {
                $dates[$k] = $set[$k];
            }
        }
        if ($dates) {
            $conds[] = $dates; // a date range is one condition
        }
        if (($set['match'] ?? 'all') === 'any' && count($conds) > 1) {
            $f['any_of'] = $conds;
        } else {
            foreach ($conds as $c) {
                if (isset($c['brand_ids'], $f['brand_ids'])) { // brand source + brand filter: both must match
                    $c['brand_ids'] = array_values(array_intersect($f['brand_ids'], $c['brand_ids'])) ?: [0];
                }
                if (isset($c['vendor_ids'], $f['vendor_ids'])) {
                    $c['vendor_ids'] = array_values(array_intersect($f['vendor_ids'], $c['vendor_ids'])) ?: [-1];
                }
                foreach ($c as $k => $v) {
                    $f[$k] = $v;
                }
            }
        }
        $want = (string) ($set['sort'] ?? 'auto');
        if ($want !== 'auto' && array_key_exists($want, Storefront::SORTS) && $want !== 'relevance') {
            $sort = $want;
        }
        return [$f, $sort];
    }

    /** The products (cards) for the settings, at most $limit. Picked products keep the order they were picked in. */
    public static function cards(array $set, int $limit): array
    {
        [$f, $sort] = self::filter($set);
        if ($f === null) {
            return [];
        }
        if ($sort === 'manual') {
            $rows = Storefront::cards($f, 'popular', 100);
            $pos = array_flip(self::ints($set['ids'] ?? ''));
            usort($rows, static fn($a, $b) => ($pos[(int) $a['id']] ?? 999) <=> ($pos[(int) $b['id']] ?? 999));
            return array_slice($rows, 0, $limit);
        }
        return Storefront::cards($f, $sort, $limit);
    }

    /** "View all" link: the typed link, or (auto) the product list / page that shows the same products. */
    public static function moreUrl(array $set): ?string
    {
        if (!empty($set['view_all'])) {
            return Menu::href((string) $set['view_all']);
        }
        if (empty($set['auto_view_all'])) {
            return null;
        }
        $src = self::source($set);
        $db = Database::getInstance();
        $q = [];
        $base = 'products';
        switch ($src) {
            case 'offers':
            case 'flash':
                return url('offers');
            case 'todays_deals': $q['deal'] = 1; $q['sort'] = 'discount'; break;
            case 'best_selling': $q['sort'] = 'popular'; break;
            case 'newest': $q['sort'] = 'newest'; break;
            case 'category':
                if ($c = Category::allById()[(int) ($set['category'] ?? 0)] ?? null) {
                    $base = 'category/' . rawurlencode($c['slug']);
                }
                break;
            case 'brand':
                if ($slug = $db->fetchColumn('SELECT slug FROM brands WHERE id = :id', ['id' => (int) ($set['brand'] ?? 0)])) {
                    $base = 'brand/' . rawurlencode((string) $slug);
                }
                break;
            case 'store':
                if ((int) ($set['store'] ?? 0) > 0 && ($slug = $db->fetchColumn("SELECT slug FROM vendors WHERE id = :id AND status = 'approved'", ['id' => (int) $set['store']]))) {
                    $base = 'seller/' . rawurlencode((string) $slug);
                }
                break;
            case 'product_type':
                $q['ptype'] = (string) ($set['product_type'] ?? '');
                break;
        }
        if ($cats = self::ints($set['in_categories'] ?? '')) {
            $q['cat'] = $cats;
        }
        if ($src !== 'brand' && ($b = self::ints($set['in_brands'] ?? ''))) {
            $q['brand'] = $b;
        }
        if ((int) ($set['min_price'] ?? 0) > 0) {
            $q['min'] = (int) $set['min_price'];
        }
        if ((int) ($set['max_price'] ?? 0) > 0) {
            $q['max'] = (int) $set['max_price'];
        }
        if (in_array((int) ($set['min_discount'] ?? 0), ShopController::DISCOUNT_STEPS, true)) {
            $q['off'] = (int) $set['min_discount'];
        }
        if (($set['stock'] ?? 'any') === 'in_stock') {
            $q['in_stock'] = 1;
        }
        if (in_array($set['rx'] ?? 'any', ['otc_only', 'rx_only'], true)) {
            $q['rx'] = $set['rx'] === 'rx_only' ? 1 : 0;
        }
        $type = (string) ($set['f_type'] ?? $set['product_type'] ?? '');
        if (!isset($q['ptype']) && ProductType::exists($type)) {
            $q['ptype'] = $type;
        }
        $sort = (string) ($set['sort'] ?? 'auto');
        if ($sort !== 'auto') {
            $q['sort'] = $sort;
        }
        return url($base) . ($q ? '?' . http_build_query($q) : '');
    }
}
