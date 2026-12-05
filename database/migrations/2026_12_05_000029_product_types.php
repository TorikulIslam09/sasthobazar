<?php
/**
 * Product types with their own fields (Admin → Catalog → Product types) + product source.
 *
 *  - product_types / product_type_fields: the 6 types (Medicine, Beauty & Personal Care, Medical Equipment,
 *    Baby Food & Baby Care, Supplements & Nutrition, Home & Kitchen) and the fields of each.
 *  - product_attributes: values of fields that have no products column (expiry date, skin type, warranty ...).
 *  - products.product_type becomes a VARCHAR holding a type slug. Old values are mapped:
 *      medicine, otc → medicine · device → equipment · general → by the product's top category.
 *    No product data is removed (generic name, strength ... stay in their columns).
 *  - products.source_type (own / external), source_name, source_ref, source_notes: where the product comes from
 *    (admin only; not the brand / manufacturer).
 * Safe to re-run.
 */
declare(strict_types=1);

return function (PDO $pdo): void {
    $col = static function (string $table, string $column) use ($pdo): bool {
        $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
        $st->execute([$table, $column]);
        return (bool) $st->fetchColumn();
    };

    $pdo->exec("CREATE TABLE IF NOT EXISTS product_types (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        slug VARCHAR(40) NOT NULL,
        name_en VARCHAR(100) NOT NULL,
        name_bn VARCHAR(100) NULL,
        icon VARCHAR(40) NOT NULL DEFAULT 'bi-box',
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        is_system TINYINT(1) NOT NULL DEFAULT 0,
        sort_order INT NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_product_types_slug (slug)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS product_type_fields (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        type_id INT UNSIGNED NOT NULL,
        field_key VARCHAR(50) NOT NULL,
        label_en VARCHAR(100) NOT NULL,
        label_bn VARCHAR(100) NULL,
        kind VARCHAR(20) NOT NULL DEFAULT 'text',
        options TEXT NULL,
        column_name VARCHAR(40) NULL,
        placeholder VARCHAR(150) NULL,
        is_required TINYINT(1) NOT NULL DEFAULT 0,
        show_on_page TINYINT(1) NOT NULL DEFAULT 1,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        sort_order INT NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_ptf_type_key (type_id, field_key),
        CONSTRAINT fk_ptf_type FOREIGN KEY (type_id) REFERENCES product_types (id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS product_attributes (
        product_id BIGINT UNSIGNED NOT NULL,
        field_key VARCHAR(50) NOT NULL,
        value TEXT NOT NULL,
        PRIMARY KEY (product_id, field_key),
        KEY idx_pattr_key (field_key),
        CONSTRAINT fk_pattr_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // the 6 types and their fields (only when missing: changes made in the admin are kept)
    $insType = $pdo->prepare('INSERT IGNORE INTO product_types (slug, name_en, name_bn, icon, is_system, sort_order) VALUES (?, ?, ?, ?, 1, ?)');
    $typeId = $pdo->prepare('SELECT id FROM product_types WHERE slug = ?');
    $hasFields = $pdo->prepare('SELECT COUNT(*) FROM product_type_fields WHERE type_id = ?');
    $insField = $pdo->prepare('INSERT INTO product_type_fields (type_id, field_key, label_en, label_bn, kind, column_name, is_required, show_on_page, options, sort_order)
                               VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $i = 0;
    foreach (ProductType::DEFAULTS as $slug => [$en, $bn, $icon, $fields]) {
        $insType->execute([$slug, $en, $bn, $icon, ++$i * 10]);
        $typeId->execute([$slug]);
        $tid = (int) $typeId->fetchColumn();
        $hasFields->execute([$tid]);
        if ((int) $hasFields->fetchColumn() === 0) {
            foreach ($fields as $n => [$key, $len, $lbn, $kind, $column, $req, $onPage, $opts]) {
                $insField->execute([$tid, $key, $len, $lbn, $kind, $column, $req, $onPage, $opts !== '' ? $opts : null, ($n + 1) * 10]);
            }
        }
    }

    // product_type: ENUM → VARCHAR, then map the old values
    $st = $pdo->query("SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'product_type'");
    if (strtolower((string) $st->fetchColumn()) === 'enum') {
        $pdo->exec("ALTER TABLE products MODIFY product_type VARCHAR(40) NOT NULL DEFAULT 'medicine'");
    }
    $pdo->exec("UPDATE products SET product_type = 'equipment' WHERE product_type = 'device'");
    // 'otc' → medicine, except OTC items under a supplements category; 'general' (and anything unknown) → by the top-level category
    $cats = [];
    foreach ($pdo->query('SELECT id, parent_id, slug, name_en FROM categories')->fetchAll(PDO::FETCH_ASSOC) as $c) {
        $cats[(int) $c['id']] = $c;
    }
    $root = static function (?int $id) use ($cats): string {
        $seen = 0;
        while ($id && isset($cats[$id]) && $cats[$id]['parent_id'] !== null && $seen++ < 20) {
            $id = (int) $cats[$id]['parent_id'];
        }
        return $id && isset($cats[$id]) ? $cats[$id]['slug'] . ' ' . $cats[$id]['name_en'] : '';
    };
    ProductType::flush();
    $known = $pdo->query('SELECT slug FROM product_types')->fetchAll(PDO::FETCH_COLUMN);
    $in = implode(',', array_map([$pdo, 'quote'], $known));
    $upd = $pdo->prepare('UPDATE products SET product_type = ? WHERE id = ?');
    foreach ($pdo->query("SELECT id, category_id, requires_prescription, product_type FROM products WHERE product_type NOT IN ($in)")->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $guess = ProductType::guessFromText($root($p['category_id'] !== null ? (int) $p['category_id'] : null), (bool) (int) $p['requires_prescription']);
        if ($p['product_type'] === 'otc' && $guess !== 'supplement') {
            $guess = 'medicine';
        }
        $upd->execute([$guess, (int) $p['id']]);
    }

    // product source
    if (!$col('products', 'source_type')) {
        $pdo->exec("ALTER TABLE products
            ADD COLUMN source_type ENUM('own','external') NOT NULL DEFAULT 'own' AFTER vendor_id,
            ADD COLUMN source_name VARCHAR(150) NULL AFTER source_type,
            ADD COLUMN source_ref VARCHAR(100) NULL AFTER source_name,
            ADD COLUMN source_notes VARCHAR(500) NULL AFTER source_ref,
            ADD KEY idx_products_source (source_type)");
    }
    $st = $pdo->query("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND INDEX_NAME = 'idx_products_type'");
    if (!(int) $st->fetchColumn()) {
        $pdo->exec('ALTER TABLE products ADD KEY idx_products_type (product_type)');
    }

    ProductType::flush();
    Permission::sync($pdo);
};
