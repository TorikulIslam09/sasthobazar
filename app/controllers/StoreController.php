<?php
declare(strict_types=1);

/**
 * Store page (/store): order-by channels, banner slider, category chips, best picks, category tiles,
 * big savings, one product row per category that has products, top-deal banners, trust strip, how to order + FAQ.
 * Every section hides itself when it has nothing real to show.
 */
class StoreController extends Controller
{
    /** sections rendered with the page; the rest are fetched when they scroll into view */
    private const EAGER_SECTIONS = 3;
    private const API_MAX_LIMIT = 60;

    public function index(): void
    {
        // top-level categories, with products counted through all their subcategories
        $all = array_filter(Category::allById(), static fn($c) => (int) $c['is_active'] === 1);
        $counts = Storefront::categoryCounts();
        $tops = [];
        foreach ($all as $c) {
            if ($c['parent_id'] !== null && isset($all[(int) $c['parent_id']])) {
                continue;
            }
            $ids = array_values(array_filter(Category::descendantIds((int) $c['id']), static fn($id) => isset($all[$id])));
            $n = 0;
            foreach ($ids as $id) {
                $n += $counts[$id] ?? 0;
            }
            $tops[] = $c + ['ids' => $ids, 'n' => $n];
        }
        usort($tops, static fn($a, $b) => [(int) $b['is_featured'], (int) $a['sort_order']] <=> [(int) $a['is_featured'], (int) $b['sort_order']]);
        $withProducts = array_values(array_filter($tops, static fn($c) => $c['n'] > 0));
        usort($withProducts, static fn($a, $b) => $b['n'] <=> $a['n']);

        // product sections (Admin → Store sections): the first few render now, the rest load while scrolling
        $sections = StoreSection::active();
        $eager = [];
        $lazy = [];
        foreach ($sections as $sec) {
            if (count($eager) < self::EAGER_SECTIONS) {
                if ($got = StoreSection::withProducts([$sec])) {
                    $eager[] = $got[0];
                }
            } elseif (StoreSection::filter($sec)) {
                $lazy[] = $sec;
            }
        }
        $ids = [];
        foreach ($eager as $r) {
            $ids = array_merge($ids, array_column($r['items'], 'id'));
        }

        $slides = Storefront::banners('store_slider');
        $customers = (int) $this->db->fetchColumn("SELECT COUNT(*) FROM users WHERE user_type = 'customer' AND deleted_at IS NULL");

        $this->view('shop/store', [
            'title'      => Seo::forStatic('store')[0],
            'metaDescription' => Seo::forStatic('store')[1],
            'banners'    => $slides ?: Storefront::banners('home_slider'),
            'deals'      => Storefront::banners('store_deals', 2),
            'tops'       => $tops,
            'tiles'      => $this->tiles($withProducts, $tops),
            'rows'       => $eager,
            'lazy'       => $lazy,
            'stats'      => [
                'products'   => Storefront::count([]),
                'brands'     => count(Storefront::allBrands()),
                'categories' => count($withProducts),
                'customers'  => $customers,
            ],
            'faqs'       => $this->db->fetchAll('SELECT * FROM faqs WHERE is_active = 1 ORDER BY sort_order, id LIMIT 6'),
            'wished'     => ShopController::wishedAmong(array_values(array_unique($ids))),
        ]);
    }

    /**
     * GET /api/shop/sections            → all sections with products: title, slug, url, total, first products
     * GET /api/shop/sections?slug=x     → one section
     * GET /api/shop/sections?slug=x&format=html → that section rendered like on the page (lazy loading)
     */
    public function apiSections(): void
    {
        $slug = Helpers::str('slug');
        if ($slug !== '') {
            $sec = StoreSection::bySlug($slug);
            $data = $sec ? StoreSection::withProducts([$sec]) : [];
        } else {
            $data = StoreSection::withProducts();
        }
        if (Helpers::str('format') === 'html') {
            $html = '';
            if ($data) {
                $r = $data[0];
                $html = View::partial('shop/_section_row', [
                    'sec' => $r['section'], 'items' => $r['items'], 'total' => $r['total'],
                    'wished' => ShopController::wishedAmong(array_column($r['items'], 'id')),
                ]);
            }
            $this->json(['ok' => true, 'html' => $html]);
        }
        if ($slug !== '' && !$data) {
            $this->json(['ok' => false, 'error' => __('section_not_found')], 404);
        }
        $this->json(['ok' => true, 'sections' => array_map(static fn($r) => [
            'title'    => StoreSection::title($r['section']),
            'slug'     => $r['section']['slug'],
            'url'      => StoreSection::url($r['section']),
            'total'    => $r['total'],
            'products' => array_map([StoreSection::class, 'productJson'], $r['items']),
        ], $data)]);
    }

    /**
     * GET /api/products?type=otc-medicine&page=1&limit=24&sort=popular
     * All products of a store section (same filter as its row and its "see all" page), paginated.
     * sort: popular (popularity) | price_asc | price_desc | discount | newest | rating
     */
    public function apiProducts(): void
    {
        $sec = StoreSection::bySlug(Helpers::str('type'));
        $def = $sec ? StoreSection::filter($sec) : null;
        if (!$def) {
            $this->json(['ok' => false, 'error' => __('section_not_found')], 404);
        }
        [$f, $sort] = $def;
        $want = Helpers::str('sort') === 'popularity' ? 'popular' : Helpers::str('sort');
        if ($want !== '' && $want !== 'relevance' && array_key_exists($want, Storefront::SORTS)) {
            $sort = $want;
        }
        $limit = max(1, min(self::API_MAX_LIMIT, (int) (Helpers::str('limit') ?: Storefront::PER_PAGE)));
        $total = Storefront::count($f);
        $pages = max(1, (int) ceil($total / $limit));
        $page = max(1, min($pages, (int) (Helpers::str('page') ?: 1)));
        $rows = $total ? Storefront::cards($f, $sort, $limit, ($page - 1) * $limit) : [];
        $this->json([
            'ok'       => true,
            'type'     => $sec['slug'],
            'title'    => StoreSection::title($sec),
            'sort'     => $sort,
            'total'    => $total,
            'page'     => $page,
            'limit'    => $limit,
            'pages'    => $pages,
            'products' => array_map([StoreSection::class, 'productJson'], $rows),
        ]);
    }

    /** Category tiles: categories with products first, then the rest, in full rows of 6 (max 18). */
    private function tiles(array $withProducts, array $tops): array
    {
        $seen = array_flip(array_map(static fn($c) => (int) $c['id'], $withProducts));
        $list = array_merge($withProducts, array_values(array_filter($tops, static fn($c) => !isset($seen[(int) $c['id']]))));
        $n = min(18, count($list));
        if ($n > 6) {
            $n -= $n % 6;
        }
        return array_slice($list, 0, $n);
    }
}
