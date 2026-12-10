<?php
declare(strict_types=1);

/**
 * Customer catalog: product listing (all / category / brand / seller), product page, live search API.
 *
 * Listing query string:
 *   q          search words (name, Bangla name, generic, strength, brand, exact SKU/barcode)
 *   brand[]    brand ids          seller[]  vendor ids (0 = sold by SasthoBazar)
 *   min, max   price range        in_stock  1 = hide out-of-stock
 *   sort       relevance|popular|newest|price_asc|price_desc|discount|rating
 *   page       page number
 */
class ShopController extends Controller
{
    /** "Discount range" choices in the filter panel (% and above) */
    public const DISCOUNT_STEPS = [10, 20, 30, 40, 50];
    /** "Price" range choices: [min, max|null] */
    public const PRICE_STEPS = [[0, 500], [500, 1000], [1000, 2000], [2000, null]];

    /** Wishlist flags for product cards (only for logged-in customers). */
    public static function wishedAmong(array $ids): array
    {
        return Auth::type() === 'customer' && $ids ? Wishlist::idsAmong((int) Auth::id(), $ids) : [];
    }

    /* ---------------- Listing ---------------- */

    public function index(): void
    {
        $this->listing(null);
    }

    public function category(string $slug): void
    {
        $cat = $this->db->fetch('SELECT * FROM categories WHERE slug = :s AND is_active = 1', ['s' => $slug]);
        if (!$cat) {
            $this->notFound();
        }
        $this->listing(['type' => 'category', 'row' => $cat]);
    }

    public function brand(string $slug): void
    {
        $brand = $this->db->fetch('SELECT * FROM brands WHERE slug = :s AND is_active = 1', ['s' => $slug]);
        if (!$brand) {
            $this->notFound();
        }
        $this->listing(['type' => 'brand', 'row' => $brand]);
    }

    /** All brands that have products on sale. */
    public function brands(): void
    {
        [$seoT, $seoD] = Seo::forStatic('brands');
        $this->view('shop/brands', [
            'title'  => $seoT,
            'metaDescription' => $seoD,
            'brands' => Storefront::allBrands(),
        ]);
    }

    /** Store section "see all": only that section's products (/store/{slug}). */
    public function section(string $slug): void
    {
        $sec = StoreSection::bySlug($slug);
        $def = $sec ? StoreSection::filter($sec) : null;
        if (!$sec || !$def) {
            http_response_code(404);
            $this->view('shop/section_missing', ['title' => __('section_not_found')]);
            return;
        }
        $this->listing(['type' => 'section', 'row' => $sec, 'filter' => $def]);
    }

    /** Sub-categories of a category section (quick filter chips on its "see all" page). */
    private function sectionSubCats(array $sec): array
    {
        $cat = StoreSection::category($sec);
        if (!$cat) {
            return [];
        }
        $counts = Storefront::categoryCounts();
        $out = [];
        foreach (Category::allById() as $c) {
            if ((int) ($c['parent_id'] ?? 0) === (int) $cat['id'] && (int) $c['is_active'] === 1) {
                $n = 0;
                foreach (Category::descendantIds((int) $c['id']) as $id) {
                    $n += $counts[$id] ?? 0;
                }
                if ($n > 0) {
                    $out[] = $c + ['n' => $n, 'ids' => Category::descendantIds((int) $c['id'])];
                }
            }
        }
        return $out;
    }

    /** Keep ticked categories in the list even when they have no products right now (so they can be unticked). */
    private function withPicked(array $facet, array $picked): array
    {
        $have = array_map('intval', array_column($facet, 'id'));
        $all = Category::allById();
        foreach (array_diff($picked, $have) as $id) {
            if (isset($all[$id])) {
                $facet[] = $all[$id] + ['n' => 0];
            }
        }
        return $facet;
    }

    public function seller(string $slug): void
    {
        $vendor = $this->db->fetch(
            "SELECT * FROM vendors WHERE slug = :s AND status = 'approved' AND deleted_at IS NULL",
            ['s' => $slug]
        );
        if (!$vendor) {
            $this->notFound();
        }
        $this->listing(['type' => 'seller', 'row' => $vendor]);
    }

    private function listing(?array $ctx): void
    {
        $q = mb_substr(Helpers::str('q'), 0, 100);
        $f = [
            'q'          => $q,
            'brand_ids'  => Storefront::intList($_GET['brand'] ?? []),
            'vendor_ids' => Storefront::intList($_GET['seller'] ?? [], true),
            'in_stock'   => Helpers::str('in_stock') === '1',
        ];
        $min = Helpers::str('min');
        $max = Helpers::str('max');
        // price range radio (pr=0-500, 500-1000, 1000-2000, 2000-) wins over the min / max boxes
        if (preg_match('/^(\d{1,7})-(\d{1,7})?$/', Helpers::str('pr'), $m)) {
            $min = $m[1] === '0' ? '' : $m[1];
            $max = $m[2] ?? '';
        }
        $off = (int) Helpers::str('off');
        $f['min_off'] = in_array($off, self::DISCOUNT_STEPS, true) ? $off : '';
        $f['forms'] = array_values(array_slice(array_filter(array_map(
            static fn($v) => is_string($v) ? mb_substr(trim($v), 0, 100) : '',
            (array) ($_GET['form'] ?? [])
        ), static fn($v) => $v !== ''), 0, 30));
        $f['pick_category_ids'] = Storefront::intList($_GET['cat'] ?? []);
        $f['discounted'] = Helpers::str('deal') === '1'; // only products on sale (Offers → "see all")
        if (in_array(Helpers::str('rx'), ['0', '1'], true)) { // 0 = no prescription needed, 1 = prescription medicines
            $f['rx'] = (int) Helpers::str('rx');
        }
        if (ProductType::exists(Helpers::str('ptype'))) {
            $f['product_type'] = Helpers::str('ptype');
        }
        $f['min_price'] = preg_match('/^\d{1,9}(\.\d{1,2})?$/', $min) ? (float) $min : '';
        $f['max_price'] = preg_match('/^\d{1,9}(\.\d{1,2})?$/', $max) ? (float) $max : '';
        if ($f['min_price'] !== '' && $f['max_price'] !== '' && $f['min_price'] > $f['max_price']) {
            [$f['min_price'], $f['max_price']] = [$f['max_price'], $f['min_price']];
        }

        $defaultSort = 'popular';
        if ($ctx && $ctx['type'] === 'section') {
            [$base, $defaultSort] = $ctx['filter'];
            $f = $base + $f; // the section's own scope + the visitor's filters
        }
        $sort = Helpers::str('sort');
        if (!array_key_exists($sort, Storefront::SORTS) || ($sort === 'relevance' && $q === '')) {
            $sort = $q !== '' ? 'relevance' : $defaultSort;
        }

        $category = null;
        if ($ctx && $ctx['type'] === 'category') {
            $category = $ctx['row'];
            $f['category_ids'] = Category::descendantIds((int) $category['id']);
        } elseif ($ctx && $ctx['type'] === 'brand') {
            $f['brand_ids'] = [(int) $ctx['row']['id']];
        } elseif ($ctx && $ctx['type'] === 'seller') {
            $f['vendor_ids'] = [(int) $ctx['row']['id']];
        }

        // seller page tabs: all / offers / recently sold / most ordered / every ordered product
        $tabs = [];
        $tab = '';
        if ($ctx && $ctx['type'] === 'seller') {
            $defs = [
                'all'     => [[], null],
                'offers'  => [['discounted' => true], 'discount'],
                'recent'  => [['sold_days' => 30], 'last_sold'],
                'top'     => [['ordered' => true], 'most_ordered'],
                'ordered' => [['ordered' => true], 'last_sold'],
            ];
            $tab = array_key_exists(Helpers::str('tab'), $defs) ? Helpers::str('tab') : 'all';
            $scope = ['vendor_ids' => $f['vendor_ids']];
            foreach ($defs as $k => [$extra, $tabSort]) {
                $tabs[$k] = Storefront::count($scope + $extra);
            }
            $f = $defs[$tab][0] + $f;
            if ($defs[$tab][1] && !array_key_exists(Helpers::str('sort'), Storefront::SORTS)) {
                $sort = $defs[$tab][1];
            }
        }

        $total = Storefront::count($f);
        $pager = new Paginator($total, Storefront::PER_PAGE);
        $products = $total > 0 ? Storefront::cards($f, $sort, Storefront::PER_PAGE, $pager->offset()) : [];

        $brandFacet = ($ctx['type'] ?? '') === 'brand' ? [] : Storefront::brandFacet($f);
        $vendorFacet = ($ctx['type'] ?? '') === 'seller' ? [] : Storefront::vendorFacet($f);
        // keep selected-but-now-empty brands visible so they can be unticked
        $missing = array_diff($f['brand_ids'], array_map('intval', array_column($brandFacet, 'id')));
        if ($missing && ($ctx['type'] ?? '') !== 'brand') {
            foreach ($missing as $id) {
                if ($b = $this->db->fetch('SELECT id, name, name_bn, slug FROM brands WHERE id = :id', ['id' => $id])) {
                    $brandFacet[] = $b + ['n' => 0];
                }
            }
        }

        if ($ctx) {
            $heading = match ($ctx['type']) {
                'section'  => StoreSection::title($ctx['row']),
                'category' => Category::label($ctx['row']),
                'brand'    => Brand::label($ctx['row']),
                'seller'   => Vendor::label($ctx['row']),
            };
        } else {
            $heading = $q !== '' ? __('shop_results_for', ['q' => $q]) : __('shop_all_products');
        }

        // SEO title + description (saved text or written from the data), "Page 2" on later pages; search results are not indexed
        [$seoT, $seoD] = match ($ctx['type'] ?? '') {
            'category' => Seo::forCategory($ctx['row']),
            'brand'    => Seo::forBrand($ctx['row']),
            'seller'   => [__('seo_seller_title', ['name' => $heading]), __('seo_seller_desc', ['name' => $heading, 'site' => __('app_name')])],
            'section'  => [$heading, __('seo_section_desc', ['name' => $heading, 'site' => __('app_name')])],
            default    => $q !== '' ? [$heading, Seo::forStatic('products')[1]] : Seo::forStatic('products'),
        };
        if ($pager->page > 1) {
            $seoT .= ' – ' . __('seo_page_n', ['n' => num($pager->page)]);
        }
        $this->view('shop/listing', [
            'topBanners'  => Storefront::banners('category_top', 2),
            'sideBanners' => Storefront::banners('sidebar', 2),
            'title'       => $seoT,
            'metaDescription' => $seoD,
            'robots'      => $q !== '' ? 'noindex, follow' : '',
            'heading'     => $heading,
            'ctx'         => $ctx,
            'f'           => $f,
            'q'           => $q,
            'sort'        => $sort,
            'products'    => $products,
            'pager'       => $pager,
            'brandFacet'  => $brandFacet,
            'catFacet'    => $this->withPicked(Storefront::categoryFacet($f), $f['pick_category_ids']),
            'formFacet'   => Storefront::formFacet($f),
            'subCats'     => ($ctx['type'] ?? '') === 'section' ? $this->sectionSubCats($ctx['row']) : [],
            'vendorFacet' => $vendorFacet,
            'tabs'        => $tabs,
            'tab'         => $tab,
            'priceRange'  => Storefront::priceRange($f),
            'catNav'      => $this->categoryNav($category),
            'crumbs'      => $category ? $this->categoryCrumbs((int) $category['id']) : [],
            'wished'      => self::wishedAmong(array_column($products, 'id')),
        ]);
    }

    /** Sidebar category list: ancestors, then children of the current category (or its siblings, or top level). */
    private function categoryNav(?array $current): array
    {
        $all = array_filter(Category::allById(), static fn($c) => (int) $c['is_active'] === 1);
        $childrenOf = static function (?int $parent) use ($all): array {
            return array_values(array_filter($all, static fn($c) => ($c['parent_id'] === null ? null : (int) $c['parent_id']) === $parent));
        };
        // full tree for the sidebar: children by parent, product counts rolled up to every ancestor, open path
        $counts = Storefront::categoryCounts();
        $kids = [];
        foreach ($all as $c) {
            $kids[$c['parent_id'] === null || !isset($all[(int) $c['parent_id']]) ? 0 : (int) $c['parent_id']][] = $c;
        }
        $total = [];
        $sum = static function (int $id) use (&$sum, &$total, $kids, $counts): int {
            $n = $counts[$id] ?? 0;
            foreach ($kids[$id] ?? [] as $k) {
                $n += $sum((int) $k['id']);
            }
            return $total[$id] = $n;
        };
        foreach ($kids[0] ?? [] as $top) {
            $sum((int) $top['id']);
        }
        $open = $current ? array_map(static fn($c) => (int) $c['id'], $this->categoryCrumbs((int) $current['id'])) : [];
        $tree = ['kids' => $kids, 'total' => $total, 'open' => $open];
        if (!$current) {
            return ['ancestors' => [], 'current' => null, 'items' => $childrenOf(null), 'tree' => $tree];
        }
        $id = (int) $current['id'];
        $items = $childrenOf($id);
        $ancestors = $this->categoryCrumbs($id);
        array_pop($ancestors); // drop the current one
        if (!$items) { // leaf: show siblings
            $items = $childrenOf($current['parent_id'] === null ? null : (int) $current['parent_id']);
        } else {
            $ancestors[] = $current;
        }
        return ['ancestors' => $ancestors, 'current' => $current, 'items' => $items, 'tree' => $tree];
    }

    /** Category chain from the top level down to $id (inclusive). */
    private function categoryCrumbs(int $id): array
    {
        $all = Category::allById();
        $chain = [];
        $guard = 0;
        while ($id && isset($all[$id]) && $guard++ < 20) {
            array_unshift($chain, $all[$id]);
            $id = $all[$id]['parent_id'] === null ? 0 : (int) $all[$id]['parent_id'];
        }
        return $chain;
    }

    /* ---------------- Live search suggestions ---------------- */

    public function suggest(): void
    {
        $key = 'suggest:' . Helpers::clientIp();
        if (RateLimiter::tooMany($key, 120)) {
            $this->json(['error' => __('too_many_requests')], 429);
        }
        RateLimiter::hit($key, 60);

        $q = mb_substr(Helpers::str('q'), 0, 100);
        $out = ['q' => $q, 'products' => [], 'categories' => [], 'brands' => [], 'all_url' => url('products?q=' . rawurlencode($q))];
        if (mb_strlen(trim($q)) < 2) {
            $this->json($out);
        }
        [$products, $cats, $brands] = Storefront::suggest($q);
        foreach ($products as $p) {
            $off = Storefront::offPercent($p);
            $out['products'][] = [
                'name'  => Storefront::name($p),
                'sub'   => Storefront::subline($p),
                'brand' => tr($p['brand_name_bn'], $p['brand_name']),
                'price' => money($p['eff_price']),
                'mrp'   => $off > 0 ? money($p['eff_mrp']) : null,
                'image' => $p['image'] ? url($p['image']) : null,
                'url'   => Storefront::url($p),
                'rx'    => (bool) $p['requires_prescription'],
                'out'   => !Storefront::inStock($p),
            ];
        }
        foreach ($cats as $c) {
            $out['categories'][] = ['name' => Category::label($c), 'url' => url('category/' . rawurlencode($c['slug']))];
        }
        foreach ($brands as $b) {
            $out['brands'][] = ['name' => Brand::label($b), 'url' => url('brand/' . rawurlencode($b['slug']))];
        }
        header('Cache-Control: private, max-age=60');
        $this->json($out);
    }

    /* ---------------- Product page ---------------- */

    public function product(string $slug): void
    {
        $p = Storefront::productBySlug($slug);
        $staffPreview = false;
        if (!$p && can('products.view')) { // admin / staff: see the page before it goes live
            $p = Storefront::productBySlug($slug, true);
            $staffPreview = (bool) $p;
        }
        if (!$p) {
            $this->notFound();
        }
        if ($staffPreview) {
            header('X-Robots-Tag: noindex, nofollow');
            header('Cache-Control: private, no-store');
            flash('warning', __('prod_preview_banner', ['status' => __('status_' . $p['status'])]) . ($p['deleted_at'] ? ' (' . __('trash') . ')' : ''));
        }
        $id = (int) $p['id'];
        $flash = Storefront::productFlash($id);
        $variants = (int) $p['has_variants'] ? Storefront::activeVariants($id) : [];
        foreach ($variants as &$v) {
            $v['pricing'] = Storefront::priceFor($v, $flash, (int) $v['id'], $p);
        }
        unset($v);

        $selected = null;
        if ($variants) {
            $want = (int) Helpers::str('variant');
            foreach ($variants as $v) {
                if ((int) $v['id'] === $want) {
                    $selected = $v;
                }
            }
            $selected ??= $variants[0];
        }
        $pricing = $selected ? $selected['pricing'] : Storefront::priceFor($p, $flash, null, $p);

        // Reviews
        $reviewTotal = Review::countApproved($id);
        $rPage = max(1, (int) Helpers::str('rpage', '1'));
        $rPages = max(1, (int) ceil($reviewTotal / Review::PER_PAGE));
        $rPage = min($rPage, $rPages);
        $myReview = Auth::type() === 'customer' ? Review::byUser((int) Auth::id(), $id) : null;

        // Same generic + strength from other brands, then same category
        $alternatives = $p['generic_name']
            ? Storefront::cards(['generic' => [$p['generic_name'], $p['strength']], 'exclude_ids' => [$id]], 'price_asc', 12)
            : [];
        $related = $p['category_id']
            ? Storefront::cards([
                'category_ids' => [(int) $p['category_id']],
                'exclude_ids'  => array_merge([$id], array_map('intval', array_column($alternatives, 'id'))),
            ], 'popular', 12)
            : [];

        Storefront::countView($id);

        [$seoT, $seoD] = Seo::forProduct($p);
        $this->view('shop/product', [
            'title'           => $seoT ?: Storefront::name($p),
            'metaDescription' => $seoD ?: ($p['short_description'] ?: Storefront::subline($p)),
            'metaImage'       => Product::images($id)[0]['path'] ?? null, // share preview picture
            'trackEvent'      => SiteCode::event('ViewContent', 'view_item', (float) $pricing['price'], [['id' => $id, 'name' => $p['name_en'], 'price' => (float) $pricing['price'], 'qty' => 1]]),
            'p'               => $p,
            'images'          => Product::images($id),
            'variants'        => $variants,
            'selected'        => $selected,
            'pricing'         => $pricing,
            'crumbs'          => $p['category_id'] ? $this->categoryCrumbs((int) $p['category_id']) : [],
            'reviews'         => $reviewTotal ? Review::approved($id, Review::PER_PAGE, ($rPage - 1) * Review::PER_PAGE) : [],
            'reviewTotal'     => $reviewTotal,
            'reviewPage'      => $rPage,
            'reviewPages'     => $rPages,
            'breakdown'       => Review::breakdown($id),
            'myReview'        => $myReview,
            'errors'          => $_SESSION['_errors'] ?? [],
            'alternatives'    => $alternatives,
            'related'         => $related,
            'wished'          => self::wishedAmong(array_merge([$id], array_column($alternatives, 'id'), array_column($related, 'id'))),
        ]);
        unset($_SESSION['_errors']);
        Helpers::clearOld();
    }
}
