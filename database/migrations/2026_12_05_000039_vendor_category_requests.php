<?php
/**
 * Sellers can ask for a category that does not exist yet (Vendor panel → Categories).
 * Admin → Categories → Requests approves it (the category is created) or rejects it with a reason. Safe to re-run.
 */
declare(strict_types=1);

return function (PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS vendor_category_requests (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        vendor_id INT UNSIGNED NOT NULL,
        parent_id INT UNSIGNED NULL,
        name_en VARCHAR(150) NOT NULL,
        name_bn VARCHAR(150) NULL,
        note VARCHAR(500) NULL,
        status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
        category_id INT UNSIGNED NULL,
        admin_note VARCHAR(500) NULL,
        decided_by INT UNSIGNED NULL,
        decided_at DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
        KEY vcr_status (status),
        KEY vcr_vendor (vendor_id, status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
};
