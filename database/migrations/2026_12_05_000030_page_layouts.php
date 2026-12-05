<?php
/**
 * Visual page builder (Admin → Page Builder): one layout per page.
 *  - page_layouts: page_key (home | store | page:{slug}), draft JSON (what the editor works on, saved automatically)
 *    and published JSON (what visitors see; NULL = the page still uses its old design)
 *  - page_layout_revisions: a copy of every published version (restore from the editor)
 * Layout JSON: {"v":1,"sections":[{id,type:"container",settings,children:[{id,type:"column",settings,children:[widgets]}]}]}
 * Safe to re-run.
 */
declare(strict_types=1);

return function (PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS page_layouts (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        page_key VARCHAR(200) NOT NULL,
        draft MEDIUMTEXT NULL,
        published MEDIUMTEXT NULL,
        published_at DATETIME NULL,
        published_by BIGINT UNSIGNED NULL,
        updated_by BIGINT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NULL,
        UNIQUE KEY uq_page_layouts_key (page_key)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS page_layout_revisions (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        page_key VARCHAR(200) NOT NULL,
        data MEDIUMTEXT NOT NULL,
        label VARCHAR(120) NULL,
        created_by BIGINT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_layout_rev_page (page_key, id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
};
