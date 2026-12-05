<?php
declare(strict_types=1);

/**
 * Store sections: the product rows on /store (Admin → Store sections), in sort_order.
 * Each section turns into a Storefront filter + default sort, so the row preview, the "see all" page
 * (/store/{slug}) and the JSON endpoints all use exactly the same product query.
 */
class StoreSection extends Model
{
    protected static string $table = 'store_sections';

    public const SOURCES = ['category', 'brand', 'featured', 'discount', 'popular', 'newest', 'flash'];
    public const MIN_ITEMS = 4;
    public const MAX_ITEMS = 20;

    /** Active sections in display order. */
    public static function active(): array
    {
        return static::db()->fetchAll('SELECT * FROM store_sections WHERE is_active = 1 ORDER BY sort_order, id');
    }

    public static function bySlug(string $slug): ?array
    {
        $row = static::db()->fetch('SELECT * FROM store_sections WHERE slug = :s AND is_active = 1', ['s' => $slug]);
        return $row ?: null;
    }

    public static function title(array $s): string
    {
        return tr($s['title_bn'] ?? null, $s['title_en'] ?? '');
    }

    public static function url(array $s): string
    {
        return url('store/' . rawurlencode($s['slug']));
    }

    /**
     * [filters, default sort] for a section, or null when its source no longer exists
     * (deleted / inactive category or brand, no running flash sale).
     */
    public static function filter(array $s): ?array
    {
        switch ($s['source']) {
            case 'category':
                $all = Category::allById();
                $id = (int) $s['ref_id'];
                if (!isset($all[$id]) || (int) $all[$id]['is_active'] !== 1) {
                    return null;
                }
                $ids = array_values(array_filter(Category::descendantIds($id), static fn($c) => isset($all[$c]) && (int) $all[$c]['is_active'] === 1));
                return [['category_ids' => $ids], 'popular'];
            case 'brand':
                return (int) $s['ref_id'] > 0 ? [['brand_ids' => [(int) $s['ref_id']]], 'popular'] : null;
            case 'featured':
                return [['featured' => 1], 'popular'];
            case 'discount':
                return [['discounted' => 1], 'discount'];
            case 'newest':
                return [[], 'newest'];
            case 'flash':
                $sale = Storefront::activeFlashSale();
                return $sale ? [['flash_sale' => (int) $sale['id']], 'discount'] : null;
            default: // popular
                return [[], 'popular'];
        }
    }

    /** The category a section is built on (for sub-category chips on the "see all" page). */
    public static function category(array $s): ?array
    {
        if ($s['source'] !== 'category') {
            return null;
        }
        return Category::allById()[(int) $s['ref_id']] ?? null;
    }

    /**
     * Sections with their preview products and total count; sections without products are left out.
     * @return array<int, array{section: array, total: int, items: array}>
     */
    public static function withProducts(?array $only = null): array
    {
        $out = [];
        foreach ($only ?? self::active() as $s) {
            $def = self::filter($s);
            if (!$def) {
                continue;
            }
            [$f, $sort] = $def;
            $total = Storefront::count($f);
            if ($total < 1) {
                continue;
            }
            $limit = max(self::MIN_ITEMS, min(self::MAX_ITEMS, (int) $s['max_items']));
            $out[] = ['section' => $s, 'total' => $total, 'items' => Storefront::cards($f, $sort, $limit)];
        }
        return $out;
    }

    /** Plain product data for the JSON endpoints (same fields the card shows). */
    public static function productJson(array $p): array
    {
        $off = Storefront::offPercent($p);
        return [
            'id'            => (int) $p['id'],
            'name'          => Storefront::name($p),
            'subline'       => Storefront::subline($p),
            'url'           => Storefront::url($p),
            'image'         => $p['image'] ? url($p['image']) : null,
            'price'         => (float) $p['eff_price'],
            'mrp'           => (float) $p['eff_mrp'],
            'discount_pct'  => $off,
            'in_stock'      => Storefront::inStock($p),
            'has_variants'  => (bool) (int) $p['has_variants'],
            'rx'            => (bool) (int) $p['requires_prescription'],
            'rating'        => (float) ($p['rating_avg'] ?? 0),
            'rating_count'  => (int) ($p['rating_count'] ?? 0),
        ];
    }
}
