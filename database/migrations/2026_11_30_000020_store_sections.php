<?php
/**
 * Store sections (Admin → Store sections): the product rows on /store, in a fixed order the admin controls.
 * source: category | brand | featured (flagged "best pick") | discount | popular | newest | flash
 * Seeded once (only when the table is empty): Best picks, Big savings, then every active top-level category.
 * Also adds the permission store_sections.manage. Safe to re-run.
 */
declare(strict_types=1);

return function (PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS store_sections (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        slug VARCHAR(120) NOT NULL,
        title_en VARCHAR(150) NOT NULL,
        title_bn VARCHAR(150) NULL,
        source ENUM('category','brand','featured','discount','popular','newest','flash') NOT NULL DEFAULT 'category',
        ref_id INT UNSIGNED NULL COMMENT 'category or brand id',
        icon VARCHAR(50) NULL,
        max_items TINYINT UNSIGNED NOT NULL DEFAULT 10,
        sort_order INT NOT NULL DEFAULT 0,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_store_sections_slug (slug),
        KEY idx_store_sections_order (is_active, sort_order)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    if (!(int) $pdo->query('SELECT COUNT(*) FROM store_sections')->fetchColumn()) {
        $ins = $pdo->prepare('INSERT INTO store_sections (slug, title_en, title_bn, source, ref_id, icon, max_items, sort_order) VALUES (?, ?, ?, ?, ?, ?, 10, ?)');
        $ins->execute(['best-picks', 'Best picks', 'সেরা বাছাই', 'popular', null, 'bi-stars', 10]);
        $ins->execute(['big-savings', 'Big savings', 'বড় সাশ্রয়', 'discount', null, 'bi-percent', 20]);
        $order = 30;
        $cats = $pdo->query('SELECT id, slug, name_en, name_bn, icon FROM categories WHERE parent_id IS NULL AND is_active = 1 ORDER BY is_featured DESC, sort_order, id')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($cats as $c) {
            $slug = preg_replace('/-\d+$/', '', $c['slug']);
            $exists = $pdo->prepare('SELECT COUNT(*) FROM store_sections WHERE slug = ?');
            $exists->execute([$slug]);
            if ((int) $exists->fetchColumn()) {
                $slug = $c['slug'];
            }
            $ins->execute([$slug, $c['name_en'], $c['name_bn'], 'category', (int) $c['id'], $c['icon'], $order]);
            $order += 10;
        }
    }

    // permission store_sections.* (registered in config/modules.php; super admin always has every permission)
    Permission::sync($pdo);
};
