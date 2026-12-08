<?php
/**
 * Popups module (Admin → Popups): promotional / banner popups and age verification, each with its own
 * place (whole site, home, chosen categories, chosen pages), trigger, frequency, device and schedule.
 * Popups that were made as a banner with the place "Popup" are moved here (same picture file) and removed from the banner list.
 * Safe to re-run.
 */
declare(strict_types=1);

return function (PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS popups (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(150) NOT NULL,
        type ENUM('promo','age') NOT NULL DEFAULT 'promo',
        title VARCHAR(200) NULL,
        title_bn VARCHAR(200) NULL,
        body TEXT NULL,
        body_bn TEXT NULL,
        image VARCHAR(255) NULL,
        link_url VARCHAR(255) NULL,
        button_text VARCHAR(60) NULL,
        button_text_bn VARCHAR(60) NULL,
        min_age TINYINT UNSIGNED NOT NULL DEFAULT 18,
        remember_days SMALLINT UNSIGNED NOT NULL DEFAULT 30,
        layout ENUM('center','corner_right','corner_left','bar_bottom') NOT NULL DEFAULT 'center',
        size ENUM('sm','md','lg') NOT NULL DEFAULT 'md',
        animation ENUM('zoom','fade','slide') NOT NULL DEFAULT 'zoom',
        show_on ENUM('all','home','products','categories','pages') NOT NULL DEFAULT 'all',
        category_ids VARCHAR(255) NULL,
        paths TEXT NULL,
        trigger_type ENUM('delay','scroll','exit') NOT NULL DEFAULT 'delay',
        trigger_value SMALLINT UNSIGNED NOT NULL DEFAULT 3,
        frequency ENUM('always','session','day','week','once') NOT NULL DEFAULT 'day',
        device ENUM('all','desktop','mobile') NOT NULL DEFAULT 'all',
        lang ENUM('all','bn','en') NOT NULL DEFAULT 'all',
        sort_order INT NOT NULL DEFAULT 0,
        starts_at DATETIME NULL,
        ends_at DATETIME NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
        KEY idx_popups_live (is_active, type)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // old banner popups → popups
    $old = $pdo->query("SELECT * FROM banners WHERE position = 'popup' ORDER BY sort_order, id")->fetchAll(PDO::FETCH_ASSOC);
    if ($old) {
        $ins = $pdo->prepare('INSERT INTO popups (name, type, title, title_bn, body, body_bn, image, link_url, button_text, trigger_type, trigger_value, frequency, lang, sort_order, starts_at, ends_at, is_active)
            VALUES (:name, \'promo\', :title, :title_bn, :body, :body_bn, :image, :link, :btn, \'delay\', :delay, \'day\', :lang, :sort, :s, :e, :a)');
        $del = $pdo->prepare('DELETE FROM banners WHERE id = :id');
        foreach ($old as $b) {
            $ins->execute([
                'name' => trim((string) $b['title']) !== '' ? mb_substr((string) $b['title'], 0, 150) : 'Popup ' . (int) $b['id'],
                'title' => $b['title'], 'title_bn' => $b['title_bn'], 'body' => $b['subtitle'], 'body_bn' => $b['subtitle_bn'],
                'image' => trim((string) $b['image']) !== '' ? $b['image'] : null, 'link' => $b['link_url'], 'btn' => $b['button_text'],
                'delay' => (int) $b['popup_delay'], 'lang' => $b['lang'], 'sort' => (int) $b['sort_order'],
                's' => $b['starts_at'], 'e' => $b['ends_at'], 'a' => (int) $b['is_active'],
            ]);
            $del->execute(['id' => $b['id']]);
        }
    }

    // master switches (Admin → Popups → Settings)
    $set = $pdo->prepare("INSERT INTO settings (`group`, `key`, `value`, `type`) SELECT 'popups', :k, :v, 'bool' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM settings WHERE `key` = :k2)");
    foreach (['popups_enabled' => '1', 'popups_skip_checkout' => '1', 'popups_skip_staff' => '0'] as $k => $v) {
        $set->execute(['k' => $k, 'v' => $v, 'k2' => $k]);
    }
};
