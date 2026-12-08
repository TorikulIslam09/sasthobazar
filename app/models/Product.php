<?php
declare(strict_types=1);

/**
 * Products (+ product_variants, product_images).
 *
 * Price fields (DB column => admin label):
 *   mrp        => "Price (MRP)"      regular price, required
 *   price      => "Sale price"       what the customer pays; equals mrp when there is no sale
 *   cost_price => "Purchase price"   internal, for margin reports
 *
 * Deleting: a product that was never ordered is removed for good (images too); an ordered product is
 * soft-deleted (deleted_at) so order history keeps working, and its slug/SKU are released for reuse.
 */
class Product extends Model
{
    protected static string $table = 'products';

    // product types are managed in Admin → Product types (ProductType::keys())
    /** where the product comes from (admin only): own stock / an outside supplier */
    public const SOURCE_TYPES = ['own', 'external'];
    public const STATUSES = ['draft', 'pending', 'active', 'inactive', 'rejected'];
    /** Statuses only users with products.approve may set */
    public const APPROVAL_STATUSES = ['active', 'rejected'];
    public const UNITS = ['pcs', 'strip', 'box', 'bottle', 'tube', 'pack', 'sachet', 'vial', 'ampoule', 'jar', 'can', 'pair', 'ml', 'l', 'g', 'kg'];
    public const DOSAGE_FORMS = ['Tablet', 'Capsule', 'Syrup', 'Suspension', 'Injection', 'Cream', 'Ointment', 'Gel', 'Drops', 'Inhaler', 'Suppository', 'Powder', 'Solution', 'Spray', 'Lotion'];
    public const MAX_IMAGES = 10;
    /** Product photos: JPG / PNG / WEBP only, at most this many pixels per side */
    public const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
    public const IMAGE_MAX_PX = 3000;
    public const MAX_VARIANTS = 30;

    public const SORTS = [
        'newest'     => 'p.id DESC',
        'updated'    => 'COALESCE(p.updated_at, p.created_at) DESC',
        'name'       => 'p.name_en ASC',
        'price_asc'  => 'p.price ASC',
        'price_desc' => 'p.price DESC',
        'stock'      => 'p.stock_qty ASC',
    ];

    public static function label(array $p): string
    {
        return tr($p['name_bn'] ?? null, $p['name_en'] ?? '');
    }

    /** Not-deleted product or null. */
    public static function findLive(int $id): ?array
    {
        return static::db()->fetch('SELECT * FROM products WHERE id = :id AND deleted_at IS NULL', ['id' => $id]);
    }

    /* ---------------- List / search ---------------- */

    /**
     * Filters: q, category_id (includes sub-categories), brand_id, vendor ('' | 'inhouse' | id),
     *          status, type, rx ('1'|'0'), stock ('low'|'out')
     */
    private static function filterSql(array $f): array
    {
        $where = [!empty($f['trash']) ? 'p.deleted_at IS NOT NULL' : 'p.deleted_at IS NULL'];
        $params = [];

        if (($f['q'] ?? '') !== '') {
            $like = '%' . addcslashes($f['q'], '%_\\') . '%';
            $where[] = '(p.name_en LIKE :q1 OR p.name_bn LIKE :q2 OR p.generic_name LIKE :q3 OR p.sku LIKE :q4 OR p.barcode = :q5)';
            $params += ['q1' => $like, 'q2' => $like, 'q3' => $like, 'q4' => $like, 'q5' => $f['q']];
        }
        if (!empty($f['category_id'])) {
            $ids = Category::descendantIds((int) $f['category_id']);
            $ph = [];
            foreach ($ids as $i => $cid) {
                $ph[] = ':c' . $i;
                $params['c' . $i] = $cid;
            }
            $where[] = 'p.category_id IN (' . implode(',', $ph) . ')';
        }
        if (!empty($f['brand_id'])) {
            $where[] = 'p.brand_id = :brand';
            $params['brand'] = (int) $f['brand_id'];
        }
        if (($f['vendor'] ?? '') === 'inhouse') {
            $where[] = 'p.vendor_id IS NULL';
        } elseif (ctype_digit((string) ($f['vendor'] ?? ''))) {
            $where[] = 'p.vendor_id = :vendor';
            $params['vendor'] = (int) $f['vendor'];
        }
        if (in_array($f['status'] ?? '', self::STATUSES, true)) {
            $where[] = 'p.status = :status';
            $params['status'] = $f['status'];
        }
        if (ProductType::exists((string) ($f['type'] ?? ''))) {
            $where[] = 'p.product_type = :type';
            $params['type'] = $f['type'];
        }
        if (in_array($f['rx'] ?? '', ['0', '1'], true)) {
            $where[] = 'p.requires_prescription = :rx';
            $params['rx'] = (int) $f['rx'];
        }
        if (in_array($f['source'] ?? '', self::SOURCE_TYPES, true)) {
            $where[] = 'p.source_type = :src';
            $params['src'] = $f['source'];
        }
        if (in_array($f['cod'] ?? '', ['0', '1'], true)) {
            $where[] = 'p.cod_available = ' . (int) $f['cod'];
        }
        if (($f['photo'] ?? '') !== '') { // products without / with their own photo
            $where[] = (($f['photo'] === 'none') ? 'NOT ' : '') . 'EXISTS (SELECT 1 FROM product_images pim WHERE pim.product_id = p.id)';
        }
        if (($f['stock'] ?? '') === 'out') {
            $where[] = 'p.track_stock = 1 AND p.stock_qty <= 0';
        } elseif (($f['stock'] ?? '') === 'low') {
            $where[] = 'p.track_stock = 1 AND p.stock_qty > 0 AND p.stock_qty <= p.low_stock_threshold';
        }
        return [' WHERE ' . implode(' AND ', $where), $params];
    }

    public static function countFiltered(array $f): int
    {
        [$w, $p] = self::filterSql($f);
        return (int) static::db()->fetchColumn('SELECT COUNT(*) FROM products p' . $w, $p);
    }

    public static function filtered(array $f, int $limit, int $offset): array
    {
        [$w, $p] = self::filterSql($f);
        $order = self::SORTS[$f['sort'] ?? ''] ?? self::SORTS['newest'];
        return static::db()->fetchAll(
            'SELECT p.*, c.name_en AS category_name_en, c.name_bn AS category_name_bn,
                    b.name AS brand_name, b.name_bn AS brand_name_bn, b.slug AS brand_slug,
                    v.shop_name AS vendor_name, v.shop_name_bn AS vendor_name_bn, v.slug AS vendor_slug,
                    c.slug AS category_slug,
                    (SELECT pi.path FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_primary DESC, pi.sort_order, pi.id LIMIT 1) AS image,
                    (SELECT COUNT(*) FROM product_variants pv WHERE pv.product_id = p.id) AS variants_count
               FROM products p
          LEFT JOIN categories c ON c.id = p.category_id
          LEFT JOIN brands b ON b.id = p.brand_id
          LEFT JOIN vendors v ON v.id = p.vendor_id' . $w . '
           ORDER BY ' . $order . ', p.id DESC
              LIMIT :lim OFFSET :off',
            $p + ['lim' => $limit, 'off' => $offset]
        );
    }

    /** Counts per status for the list tabs (non-deleted). */
    public static function statusCounts(): array
    {
        $rows = static::db()->fetchAll('SELECT status, COUNT(*) n FROM products WHERE deleted_at IS NULL GROUP BY status');
        return array_map('intval', array_column($rows, 'n', 'status'));
    }

    public static function trashCount(): int
    {
        return (int) static::db()->fetchColumn('SELECT COUNT(*) FROM products WHERE deleted_at IS NOT NULL');
    }

    /** Move to the Trash: hidden everywhere, status / slug / SKU kept so it can be restored as it was. */
    public static function trash(int $id): bool
    {
        $p = self::findLive($id);
        if (!$p) {
            return false;
        }
        static::db()->update('products', ['deleted_at' => date('Y-m-d H:i:s')], 'id = :id', ['id' => $id]);
        Audit::log('products.trash', 'products', $id, ['name_en' => $p['name_en']], ['deleted_at' => 'now']);
        return true;
    }

    /** Back from the Trash. Products archived before the Trash existed get their old web address back when it is free. */
    public static function restore(int $id): bool
    {
        $db = static::db();
        $p = $db->fetch('SELECT * FROM products WHERE id = :id AND deleted_at IS NOT NULL', ['id' => $id]);
        if (!$p) {
            return false;
        }
        $set = ['deleted_at' => null];
        $suffix = '-del' . $id;
        if (str_ends_with((string) $p['slug'], $suffix)) {
            $old = substr((string) $p['slug'], 0, -strlen($suffix));
            $set['slug'] = $old !== '' && !self::slugExists($old, $id) ? $old : $p['slug'];
        }
        $db->update('products', $set, 'id = :id', ['id' => $id]);
        Audit::log('products.restore', 'products', $id, ['deleted_at' => $p['deleted_at']], ['deleted_at' => null]);
        return true;
    }

    /* ---------------- Uniqueness ---------------- */

    public static function slugExists(string $slug, int $exceptId = 0): bool
    {
        return (bool) static::db()->fetchColumn('SELECT 1 FROM products WHERE slug = :s AND id <> :id', ['s' => $slug, 'id' => $exceptId]);
    }

    /** Slug source: name + strength, unless the name already contains the strength ("Napa 500 mg Tablet"). */
    public static function slugBase(string $name, ?string $strength): string
    {
        $strength = trim((string) $strength);
        return ($strength === '' || str_contains(mb_strtolower($name), mb_strtolower($strength))) ? $name : $name . ' ' . $strength;
    }

    public static function uniqueSlug(string $text, int $exceptId = 0): string
    {
        $base = mb_substr(Helpers::slugify($text), 0, 260);
        $slug = $base;
        $i = 2;
        while (self::slugExists($slug, $exceptId)) {
            $slug = $base . '-' . $i++;
        }
        return $slug;
    }

    /** SKU is unique per seller (vendor_id NULL = in-house; NULL-safe compare, the DB index can't enforce that case). */
    public static function skuExists(string $sku, ?int $vendorId, int $exceptId = 0): bool
    {
        return (bool) static::db()->fetchColumn(
            'SELECT 1 FROM products WHERE sku = :sku AND vendor_id <=> :v AND id <> :id',
            ['sku' => $sku, 'v' => $vendorId, 'id' => $exceptId]
        );
    }

    public static function findBySku(string $sku, ?int $vendorId): ?array
    {
        return static::db()->fetch(
            'SELECT * FROM products WHERE sku = :sku AND vendor_id <=> :v AND deleted_at IS NULL LIMIT 1',
            ['sku' => $sku, 'v' => $vendorId]
        );
    }

    /* ---------------- Variant option groups (Size, Color, ...) ---------------- */

    public const MAX_OPTION_GROUPS = 3;
    public const MAX_OPTION_VALUES = 30;
    public const OPTION_STYLES = ['button', 'color'];

    /**
     * Cleaned option groups from products.variant_options (JSON string) or posted data.
     * @return list<array{name_en: string, name_bn: string, style: string, values: list<array{en: string, bn: string, hex: string}>}>
     */
    public static function optionGroups(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }
        if (!is_array($raw)) {
            return [];
        }
        $cut = static fn($v, int $n) => mb_substr(trim(is_scalar($v) ? (string) $v : ''), 0, $n);
        $out = [];
        foreach (array_slice(array_values($raw), 0, self::MAX_OPTION_GROUPS) as $g) {
            if (!is_array($g) || ($name = $cut($g['name_en'] ?? '', 40)) === '') {
                continue;
            }
            $vals = [];
            $seen = [];
            foreach (array_slice(array_values((array) ($g['values'] ?? [])), 0, self::MAX_OPTION_VALUES) as $v) {
                $en = is_array($v) ? $cut($v['en'] ?? '', 60) : '';
                if ($en === '' || isset($seen[mb_strtolower($en)])) {
                    continue;
                }
                $seen[mb_strtolower($en)] = true;
                $hex = (string) ($v['hex'] ?? '');
                $vals[] = ['en' => $en, 'bn' => $cut($v['bn'] ?? '', 60), 'hex' => preg_match('/^#[0-9a-fA-F]{6}$/', $hex) ? strtolower($hex) : ''];
            }
            if ($vals) {
                $out[] = ['name_en' => $name, 'name_bn' => $cut($g['name_bn'] ?? '', 40),
                          'style' => in_array($g['style'] ?? '', self::OPTION_STYLES, true) ? $g['style'] : 'button', 'values' => $vals];
            }
        }
        return $out;
    }

    /** A variant's value per group (English value, as defined in the group), or null when it does not fit the groups. */
    public static function variantOptions(mixed $raw, array $groups): ?array
    {
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }
        if (!$groups || !is_array($raw) || count($raw) !== count($groups)) {
            return null;
        }
        $out = [];
        foreach (array_values($groups) as $i => $g) {
            $want = trim(is_scalar($raw[$i] ?? null) ? (string) $raw[$i] : '');
            $hit = null;
            foreach ($g['values'] as $v) {
                if (strcasecmp($v['en'], $want) === 0) {
                    $hit = $v['en'];
                }
            }
            if ($hit === null) {
                return null;
            }
            $out[] = $hit;
        }
        return $out;
    }

    /** "16FR / Red" (or the Bangla values) for a variant's options. */
    public static function optionName(array $opts, array $groups, bool $bn): string
    {
        $parts = [];
        foreach (array_values($opts) as $i => $val) {
            $label = $val;
            foreach ($groups[$i]['values'] ?? [] as $v) {
                if ($v['en'] === $val && $bn && $v['bn'] !== '') {
                    $label = $v['bn'];
                }
            }
            $parts[] = $label;
        }
        return mb_substr(implode(' / ', $parts), 0, 150);
    }

    /* ---------------- Variants ---------------- */

    public static function variants(int $productId): array
    {
        return static::db()->fetchAll('SELECT * FROM product_variants WHERE product_id = :p ORDER BY is_default DESC, id', ['p' => $productId]);
    }

    /**
     * Replace the product's variants with $rows (already validated).
     * Row with 'id' => update that variant; without => insert. Variants missing from $rows are deleted,
     * unless they have stock batches or order history - those are deactivated instead.
     * @return array{added:int, updated:int, removed:int, deactivated:int}
     */
    public static function syncVariants(int $productId, array $rows): array
    {
        $db = static::db();
        $existing = array_column(self::variants($productId), null, 'id');
        $keep = [];
        $stats = ['added' => 0, 'updated' => 0, 'removed' => 0, 'deactivated' => 0];

        $hasDefault = false;
        foreach ($rows as $r) {
            $hasDefault = $hasDefault || !empty($r['is_default']);
        }

        foreach (array_values($rows) as $i => $r) {
            $data = [
                'name_en'         => $r['name_en'],
                'name_bn'         => $r['name_bn'] ?: null,
                'options'         => ($r['options'] ?? '') ?: null,
                'sku'             => $r['sku'] ?: null,
                'barcode'         => $r['barcode'] ?: null,
                'unit_multiplier' => (int) ($r['unit_multiplier'] ?: 1),
                'mrp'             => $r['mrp'],
                'price'           => $r['price'] !== '' ? $r['price'] : $r['mrp'],
                'cost_price'      => $r['cost_price'] !== '' ? $r['cost_price'] : null,
                'is_default'      => ($hasDefault ? (int) !empty($r['is_default']) : (int) ($i === 0)),
                'is_active'       => (int) !empty($r['is_active']),
            ];
            $id = (int) ($r['id'] ?? 0);
            if ($id && isset($existing[$id])) {
                $db->update('product_variants', $data, 'id = :id AND product_id = :p', ['id' => $id, 'p' => $productId]);
                $keep[] = $id;
                $stats['updated']++;
            } else {
                $keep[] = $db->insert('product_variants', $data + ['product_id' => $productId]);
                $stats['added']++;
            }
        }

        foreach ($existing as $id => $v) {
            if (in_array((int) $id, $keep, true)) {
                continue;
            }
            $used = $db->fetchColumn(
                'SELECT (SELECT COUNT(*) FROM inventory_batches WHERE variant_id = :a) + (SELECT COUNT(*) FROM order_items WHERE variant_id = :b)',
                ['a' => $id, 'b' => $id]
            );
            if ((int) $used > 0) {
                $db->update('product_variants', ['is_active' => 0, 'is_default' => 0], 'id = :id', ['id' => $id]);
                $stats['deactivated']++;
            } else {
                $db->delete('product_variants', 'id = :id', ['id' => $id]);
                $stats['removed']++;
            }
        }

        $db->update('products', ['has_variants' => (int) ($keep !== [])], 'id = :id', ['id' => $productId]);
        if (array_filter($stats)) {
            Audit::log('products.variants', 'products', $productId, null, $stats);
        }
        return $stats;
    }

    /* ---------------- Images ---------------- */

    public static function images(int $productId): array
    {
        return static::db()->fetchAll('SELECT * FROM product_images WHERE product_id = :p ORDER BY is_primary DESC, sort_order, id', ['p' => $productId]);
    }

    /** Make sure exactly one image is primary (the chosen one, else the first by sort order). */
    public static function normalizePrimaryImage(int $productId, ?int $primaryId = null): void
    {
        $db = static::db();
        $ids = array_map('intval', array_column(
            $db->fetchAll('SELECT id FROM product_images WHERE product_id = :p ORDER BY is_primary DESC, sort_order, id', ['p' => $productId]),
            'id'
        ));
        if (!$ids) {
            return;
        }
        $primaryId = ($primaryId && in_array($primaryId, $ids, true)) ? $primaryId : $ids[0];
        $db->query('UPDATE product_images SET is_primary = (id = :id) WHERE product_id = :p', ['id' => $primaryId, 'p' => $productId]);
    }

    /* ---------------- Delete ---------------- */

    /** @return string 'deleted' (gone for good) or 'archived' (soft-deleted because it has orders) */
    public static function remove(int $id): string
    {
        $db = static::db();
        $product = self::find($id);
        if (!$product) {
            return 'deleted';
        }
        // in orders or purchase records: keep the row (history must stay readable), hide it instead
        $ordered = (int) $db->fetchColumn('SELECT COUNT(*) FROM order_items WHERE product_id = :p', ['p' => $id]) > 0
            || (int) $db->fetchColumn('SELECT COUNT(*) FROM purchase_order_items WHERE product_id = :p', ['p' => $id]) > 0
            || (int) $db->fetchColumn('SELECT COUNT(*) FROM grn_items WHERE product_id = :p', ['p' => $id]) > 0;

        if ($ordered) {
            $db->update('products', [
                'deleted_at' => date('Y-m-d H:i:s'),
                'status'     => 'inactive',
                'slug'       => str_ends_with((string) $product['slug'], '-del' . $id) ? $product['slug'] : mb_substr($product['slug'], 0, 250) . '-del' . $id,
                'sku'        => null, // free the SKU for reuse
            ], 'id = :id', ['id' => $id]);
            Audit::log('products.delete', 'products', $id, ['name_en' => $product['name_en'], 'sku' => $product['sku'], 'slug' => $product['slug']], ['soft_deleted' => true]);
            return 'archived';
        }

        $paths = array_column(self::images($id), 'path');
        // Stock history points at the product, its variants and its batches; removing it first avoids the
        // MySQL clash between those cascade paths (error 1452). Images and other links still cascade.
        $db->transaction(static function (Database $db) use ($id): void {
            $db->query('DELETE FROM stock_movements WHERE product_id = :p', ['p' => $id]);
            $db->query('DELETE FROM inventory_batches WHERE product_id = :p', ['p' => $id]);
            $db->query('DELETE FROM product_variants WHERE product_id = :p', ['p' => $id]);
            self::deleteById($id); // audited by Model
        });
        foreach ($paths as $p) {
            Upload::delete($p);
        }
        return 'deleted';
    }
}
