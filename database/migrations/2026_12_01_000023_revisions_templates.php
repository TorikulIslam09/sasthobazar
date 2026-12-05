<?php
/**
 * Page builder: revision history (a snapshot of a page's sections after every change; preview + restore)
 * and the template library (a saved section or a whole page, insertable on any page; export / import as JSON).
 * Safe to re-run.
 */
declare(strict_types=1);

return function (PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS page_revisions (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        page_key VARCHAR(200) NOT NULL,
        label VARCHAR(190) NOT NULL,
        snapshot LONGTEXT NOT NULL COMMENT 'JSON: every page_sections row of the page',
        section_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        created_by BIGINT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_page_revisions_page (page_key, id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS section_templates (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(150) NOT NULL,
        kind ENUM('section','page') NOT NULL DEFAULT 'section',
        data LONGTEXT NOT NULL COMMENT 'JSON: list of sections (type, titles, settings, style, position)',
        section_count SMALLINT UNSIGNED NOT NULL DEFAULT 1,
        created_by BIGINT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
        KEY idx_section_templates_kind (kind, name)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
};
