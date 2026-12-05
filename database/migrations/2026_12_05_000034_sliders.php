<?php
/**
 * Named sliders: create as many sliders as needed ("Home hero", "Diabetes offer", "Eid sale"), each with its own slides.
 * A slide is a banner row with position = 'slider' and slider_id = the slider. A slider can replace the home page or
 * store page main slider (show_on), or be placed on any page with the page builder's Slider section. Safe to re-run.
 */
declare(strict_types=1);

return function (PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS sliders (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        name VARCHAR(120) NOT NULL,
        note VARCHAR(255) NULL,
        show_on ENUM('none','home','store') NOT NULL DEFAULT 'none' COMMENT 'home/store = used as that page''s main slider',
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        sort_order INT NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $col = static fn(string $c): bool => (bool) $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'banners' AND COLUMN_NAME = '{$c}'")->fetchColumn();
    $type = (string) $pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'banners' AND COLUMN_NAME = 'position'")->fetchColumn();
    if (!str_contains($type, "'slider'")) {
        $pdo->exec("ALTER TABLE banners MODIFY position ENUM('home_slider','home_middle','home_bottom','category_top','sidebar','popup','store_slider','store_deals','slider') NOT NULL DEFAULT 'home_slider'");
    }
    if (!$col('slider_id')) {
        $pdo->exec("ALTER TABLE banners ADD slider_id INT UNSIGNED NULL COMMENT 'named slider (position = slider)' AFTER position,
                    ADD KEY idx_banners_slider (slider_id, is_active, sort_order)");
    }
};
