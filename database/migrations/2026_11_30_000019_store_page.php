<?php
/**
 * Store page (/store):
 *  - banner positions store_slider (store page slider) and store_deals (two wide "top deals" banners)
 *  - setting social.messenger_url (Messenger "order by" button; empty = hidden)
 *  - "Store" link in the header and mobile menus (only when no menu item points to /store yet)
 * Safe to re-run.
 */
declare(strict_types=1);

return function (PDO $pdo): void {
    $col = $pdo->query("SHOW COLUMNS FROM banners LIKE 'position'")->fetch(PDO::FETCH_ASSOC);
    if ($col && !str_contains($col['Type'], 'store_slider')) {
        $pdo->exec("ALTER TABLE banners MODIFY position ENUM('home_slider','home_middle','home_bottom','category_top','sidebar','popup','store_slider','store_deals') NOT NULL DEFAULT 'home_slider'");
    }
    $pdo->prepare("INSERT IGNORE INTO settings (`group`, `key`, `value`, `type`, `label`, `is_public`) VALUES ('social', 'messenger_url', '', 'string', 'Messenger link (https://m.me/yourpage)', 1)")->execute();
    $has = (int) $pdo->query("SELECT COUNT(*) FROM menu_items WHERE url IN ('store', '/store')")->fetchColumn();
    if (!$has) {
        $ins = $pdo->prepare('INSERT INTO menu_items (location, label_en, label_bn, url, icon, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)');
        $ins->execute(['header', 'Store', 'স্টোর', 'store', null, 20]);
        $ins->execute(['mobile', 'Store', 'স্টোর', 'store', 'bi-shop', 5]);
    }
};
